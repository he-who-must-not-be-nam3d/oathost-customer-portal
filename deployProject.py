#!/usr/bin/env python3
"""Safely deploy an Oathost Portal ZIP on the CyberPanel VPS.

Run this from /home/my.oathost.com/deploy as root. The script deploys the ZIP
beside itself to /home/my.oathost.com/portal-app, keeps the live .env and
storage data out of the code sync, and makes a protected PostgreSQL backup
before it changes application files or runs migrations. It never edits the
OpenLiteSpeed vhost and never rolls the database back automatically.
"""

from __future__ import annotations

import argparse
import base64
import hashlib
import json
import logging
import os
import pwd
import re
import shutil
import stat
import subprocess
import sys
import tarfile
import tempfile
import urllib.error
import urllib.request
import zipfile
from dataclasses import dataclass, field
from datetime import datetime
from pathlib import Path, PurePosixPath
from urllib.parse import parse_qs, unquote, urlparse

LOG = logging.getLogger("deployProject")

APP_DIR_DEFAULT = Path("/home/my.oathost.com/portal-app")
SITE_USER_DEFAULT = "myoat9367"
PHP_BIN_DEFAULT = Path("/usr/local/lsws/lsphp83/bin/php")
HEALTH_URL_DEFAULT = "https://my.oathost.com/login"

PRESERVED_PATHS = (
    PurePosixPath(".env"),
    PurePosixPath("storage"),
    PurePosixPath("vendor"),
    PurePosixPath("bootstrap/cache"),
    PurePosixPath("public/storage"),
)

PROTECTED_FILE_PATTERNS = (
    ".env",
    ".env.*",
    "auth.json",
    ".netrc",
    ".pgpass",
    ".npmrc",
    ".my.cnf",
    "credentials.json",
    "secrets.json",
    "secret.json",
    "*.secret",
    "*.secrets",
    "*.pem",
    "*.key",
    "*.crt",
    "*.csr",
    "*.p12",
    "*.pfx",
    "*.jks",
    "*.keystore",
    "id_rsa*",
    "id_dsa*",
    "id_ecdsa*",
    "id_ed25519*",
    "*.sql",
    "*.sql.gz",
    "*.dump",
    "*.sqlite",
    "*.sqlite3",
)

REQUIRED_PACKAGE_FILES = (
    "artisan",
    "composer.json",
    "composer.lock",
    ".env.example",
    "public/index.php",
    "public/build/manifest.json",
)


class DeployError(RuntimeError):
    """A deployment precondition or operation failed."""


@dataclass
class DeployConfig:
    deploy_dir: Path
    archive: Path
    app_dir: Path
    site_user: str
    php_bin: Path
    composer_bin: Path
    backup_dir: Path
    health_url: str
    dry_run: bool
    assume_yes: bool
    keep_staging: bool
    site_uid: int
    site_gid: int
    staging_dir: Path | None = None
    package_root: Path | None = None
    manifest: dict = field(default_factory=dict)
    old_manifest: dict = field(default_factory=dict)
    env_values: dict = field(default_factory=dict)
    database: dict = field(default_factory=dict)
    env_hash_before: str = ""
    database_backup: Path | None = None
    env_backup: Path | None = None
    code_backup: Path | None = None
    vendor_backup: Path | None = None
    mutations: list[tuple[Path, Path | None]] = field(default_factory=list)
    created_directories: list[Path] = field(default_factory=list)
    maintenance_enabled: bool = False
    code_changed: bool = False
    migrations_started: bool = False
    warnings: list[str] = field(default_factory=list)
    release_id: str = "unknown"
    timestamp: str = ""


def configure_logging(verbose: bool = False) -> None:
    logging.basicConfig(
        level=logging.DEBUG if verbose else logging.INFO,
        format="%(levelname)s: %(message)s",
    )


def run(
    command: list[str],
    *,
    cwd: Path | None = None,
    env: dict[str, str] | None = None,
    capture: bool = False,
    check: bool = True,
    timeout: int | None = None,
) -> subprocess.CompletedProcess:
    LOG.debug("Running: %s", " ".join(str(part) for part in command))

    try:
        result = subprocess.run(
            [str(part) for part in command],
            cwd=str(cwd) if cwd else None,
            env=env,
            capture_output=capture,
            text=True,
            check=False,
            timeout=timeout,
        )
    except (OSError, subprocess.SubprocessError) as exception:
        raise DeployError(f"Could not run command: {exception}") from exception

    if check and result.returncode != 0:
        detail = ""
        if capture:
            lines = (result.stderr or result.stdout or "").strip().splitlines()
            detail = lines[-1] if lines else ""
        raise DeployError(
            f"Command failed ({result.returncode}): {' '.join(str(part) for part in command)}"
            +(f" :: {detail}" if detail else "")
        )

    return result


def sha256_file(path: Path) -> str:
    digest = hashlib.sha256()

    with path.open("rb") as handle:
        for chunk in iter(lambda: handle.read(1024 * 1024), b""):
            digest.update(chunk)

    return digest.hexdigest()


def safe_relative_path(value: str) -> PurePosixPath:
    if "\\" in value:
        raise DeployError(f"Unsafe Windows-style path in archive manifest: {value}")

    relative = PurePosixPath(value)

    if relative.is_absolute() or not relative.parts or any(part in {"", ".", ".."} for part in relative.parts):
        raise DeployError(f"Unsafe path in package: {value}")

    return relative


def is_preserved(relative: PurePosixPath) -> bool:
    return any(relative == protected or protected in relative.parents for protected in PRESERVED_PATHS)


def is_migration(relative: PurePosixPath) -> bool:
    return len(relative.parts) >= 3 and relative.parts[:2] == ("database", "migrations")


def is_protected_file(relative: PurePosixPath) -> bool:
    if relative.name == ".env.example":
        return False

    return any(fnmatch_pattern(relative.name, pattern) for pattern in PROTECTED_FILE_PATTERNS)


def fnmatch_pattern(name: str, pattern: str) -> bool:
    from fnmatch import fnmatch

    return fnmatch(name, pattern)


def validate_archive(archive_path: Path) -> dict:
    if not archive_path.is_file():
        raise DeployError(f"Deployment ZIP not found: {archive_path}")

    if not zipfile.is_zipfile(archive_path):
        raise DeployError(f"Not a ZIP archive: {archive_path}")

    with zipfile.ZipFile(archive_path, "r") as archive:
        corrupt = archive.testzip()

        if corrupt:
            raise DeployError(f"ZIP integrity check failed at {corrupt}")

        names = {PurePosixPath(info.filename).as_posix() for info in archive.infolist() if not info.is_dir()}

        for info in archive.infolist():
            if info.is_dir():
                continue

            relative = safe_relative_path(info.filename)
            mode = (info.external_attr >> 16) & 0o170000

            if mode == stat.S_IFLNK:
                raise DeployError(f"Symbolic links are not allowed in deployment ZIPs: {info.filename}")

            if relative.name == ".env" or (relative.name.startswith(".env.") and relative.name != ".env.example"):
                raise DeployError(f"ZIP contains a forbidden environment file: {info.filename}")

            if relative.parts[0] in {"vendor", "node_modules"}:
                raise DeployError(f"ZIP must not package runtime/dependency data: {info.filename}")
            if relative.parts[0] == "storage" and relative.name != ".gitignore":
                raise DeployError(f"ZIP must not contain local storage data: {info.filename}")

            if is_protected_file(relative):
                raise DeployError(f"ZIP contains a protected/credential file: {info.filename}")

        missing = [relative for relative in REQUIRED_PACKAGE_FILES if relative not in names]

        if missing:
            raise DeployError("ZIP is missing required deployment files: "+", ".join(missing))

        try:
            manifest = json.loads(archive.read("EXPORT_MANIFEST.json"))
        except (KeyError, json.JSONDecodeError, UnicodeDecodeError) as exception:
            raise DeployError(f"Invalid or missing EXPORT_MANIFEST.json: {exception}") from exception

        entries = manifest.get("files")

        if not isinstance(entries, list):
            raise DeployError("EXPORT_MANIFEST.json does not contain a file list.")

        manifest_paths: set[str] = set()

        for entry in entries:
            if not isinstance(entry, dict) or not isinstance(entry.get("path"), str):
                raise DeployError("EXPORT_MANIFEST.json contains an invalid file entry.")

            relative = safe_relative_path(entry["path"]).as_posix()

            if relative in manifest_paths:
                raise DeployError(f"EXPORT_MANIFEST.json lists the same file more than once: {relative}")

            manifest_paths.add(relative)

            if relative not in names:
                raise DeployError(f"Manifest file is missing from the ZIP: {relative}")

            content = archive.read(relative)

            if len(content) != entry.get("size") or hashlib.sha256(content).hexdigest() != entry.get("sha256"):
                raise DeployError(f"ZIP file does not match the export manifest: {relative}")

        if names != manifest_paths | {"EXPORT_MANIFEST.json"}:
            raise DeployError("The ZIP contains files not listed in EXPORT_MANIFEST.json or the manifest does not cover every file.")

        try:
            vite_manifest = json.loads(archive.read("public/build/manifest.json"))
        except (KeyError, json.JSONDecodeError, UnicodeDecodeError) as exception:
            raise DeployError(f"Invalid Vite manifest in ZIP: {exception}") from exception

        for entry in vite_manifest.values():
            if not isinstance(entry, dict):
                raise DeployError("Vite manifest entry is invalid.")

            assets = [entry.get("file"), *entry.get("css", []), *entry.get("assets", [])]

            for asset in filter(None, assets):
                path = f"public/build/{safe_relative_path(asset).as_posix()}"
                if path not in names:
                    raise DeployError(f"Vite manifest references an asset missing from the ZIP: {path}")

    return manifest


def extract_archive(archive_path: Path, staging_dir: Path) -> None:
    if staging_dir.exists():
        if not staging_dir.is_dir() or any(staging_dir.iterdir()):
            raise DeployError(f"Staging path must be a new empty directory: {staging_dir}")
        os.chmod(staging_dir, 0o700)
    else:
        staging_dir.mkdir(mode=0o700, parents=True, exist_ok=False)
    root = staging_dir.resolve()

    with zipfile.ZipFile(archive_path, "r") as archive:
        for info in archive.infolist():
            relative = safe_relative_path(info.filename.rstrip("/"))
            target = staging_dir.joinpath(*relative.parts)
            resolved = target.resolve()

            if resolved != root and root not in resolved.parents:
                raise DeployError(f"Archive entry escapes the staging directory: {info.filename}")

            if info.is_dir():
                target.mkdir(mode=0o750, parents=True, exist_ok=True)
                continue

            target.parent.mkdir(mode=0o750, parents=True, exist_ok=True)
            with archive.open(info, "r") as source, target.open("wb") as destination:
                shutil.copyfileobj(source, destination)

            mode = (info.external_attr >> 16) & 0o777
            os.chmod(target, mode or 0o644)

    if not (staging_dir / "artisan").is_file():
        raise DeployError("Extracted ZIP does not have artisan at its root.")


def php_environment(php_bin: Path, app_dir: Path, env_file: Path) -> dict[str, str | None]:
    autoload = app_dir / "vendor/autoload.php"

    if not autoload.is_file():
        raise DeployError(f"Composer dependencies are missing from the current app: {autoload}")

    helper_code = r'''<?php
require $argv[1];
$values = \Dotenv\Dotenv::parse(file_get_contents($argv[2]));
    $keys = ['APP_KEY', 'APP_ENV', 'APP_URL', 'APP_DEBUG', 'DB_CONNECTION', 'DB_URL', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'DB_SSLMODE', 'DB_CONNECT_TIMEOUT'];
$result = [];
foreach ($keys as $key) {
    $result[$key] = $values[$key] ?? null;
}
echo base64_encode(json_encode($result, JSON_THROW_ON_ERROR));
'''
    with tempfile.NamedTemporaryFile("w", suffix=".php", prefix="oathost-env-", delete=False) as helper:
        helper.write(helper_code)
        helper_path = Path(helper.name)
    os.chmod(helper_path, 0o600)

    try:
        result = run([str(php_bin), str(helper_path), str(autoload), str(env_file)], capture=True)
    finally:
        helper_path.unlink(missing_ok=True)

    try:
        decoded = base64.b64decode(result.stdout.strip(), validate=True)
        values = json.loads(decoded)
    except (ValueError, json.JSONDecodeError) as exception:
        raise DeployError("Could not safely parse the production .env file.") from exception

    return values


def postgres_config(values: dict[str, str | None]) -> dict[str, str]:
    if values.get("DB_CONNECTION") != "pgsql":
        raise DeployError("This application is configured for PostgreSQL; DB_CONNECTION must be pgsql.")

    url = values.get("DB_URL") or ""
    if url:
        parsed = urlparse(url)
        if parsed.scheme not in {"pgsql", "postgres", "postgresql"}:
            raise DeployError("DB_URL must use a PostgreSQL scheme.")
        query = parse_qs(parsed.query)
        config = {
            "host": parsed.hostname or "127.0.0.1",
            "port": str(parsed.port or 5432),
            "database": unquote(parsed.path.lstrip("/")),
            "username": unquote(parsed.username or ""),
            "password": unquote(parsed.password or ""),
            "sslmode": (query.get("sslmode", ["prefer"])[0]),
            "connect_timeout": "5",
        }
    else:
        config = {
            "host": values.get("DB_HOST") or "127.0.0.1",
            "port": values.get("DB_PORT") or "5432",
            "database": values.get("DB_DATABASE") or "",
            "username": values.get("DB_USERNAME") or "",
            "password": values.get("DB_PASSWORD") or "",
            "sslmode": values.get("DB_SSLMODE") or "prefer",
            "connect_timeout": values.get("DB_CONNECT_TIMEOUT") or "5",
        }

    if not config["database"] or not config["username"]:
        raise DeployError(".env must set DB_DATABASE and DB_USERNAME before deployment.")

    return config


def backup_environment(config: DeployConfig) -> Path:
    config.backup_dir.mkdir(mode=0o700, parents=True, exist_ok=True)
    os.chmod(config.backup_dir, 0o700)
    target = config.backup_dir / f"env-{config.timestamp}.env"
    shutil.copy2(config.app_dir / ".env", target)
    os.chmod(target, 0o600)
    config.env_hash_before = sha256_file(config.app_dir / ".env")
    return target


def backup_code_tree(app_dir: Path, backup_dir: Path, timestamp: str) -> Path:
    backup_dir.mkdir(mode=0o700, parents=True, exist_ok=True)
    os.chmod(backup_dir, 0o700)
    target = backup_dir / f"code-{timestamp}.tar.gz"

    with tarfile.open(target, "w:gz") as archive:
        for path in sorted(app_dir.rglob("*")):
            relative = path.relative_to(app_dir)

            if any(part in {"storage", ".git"} for part in relative.parts):
                continue
            if relative.parts[:2] == ("public", "storage"):
                continue
            if relative.parts[:2] == ("bootstrap", "cache"):
                continue
            if is_protected_file(relative) or path.is_symlink():
                continue
            if path.is_file():
                archive.add(path, arcname=relative.as_posix(), recursive=False)

    if target.stat().st_size == 0:
        raise DeployError("Application code backup is empty; refusing to deploy.")

    os.chmod(target, 0o600)
    return target


def backup_env_file(env_file: Path, backup_dir: Path, timestamp: str) -> Path:
    backup_dir.mkdir(mode=0o700, parents=True, exist_ok=True)
    os.chmod(backup_dir, 0o700)
    target = backup_dir / f"env-{timestamp}.env"
    shutil.copy2(env_file, target)
    os.chmod(target, 0o600)
    return target


def validate_pg_dump(php_bin: Path, app_dir: Path, env_file: Path) -> None:
    if shutil.which("pg_dump") is None or shutil.which("pg_restore") is None:
        raise DeployError("pg_dump and pg_restore are required for a pre-deploy PostgreSQL backup. No app files were changed.")

    database = postgres_config(php_environment(php_bin, app_dir, env_file))
    if not database["database"] or not database["username"]:
        raise DeployError("The live .env must define a PostgreSQL database and user before deploy.")


def create_pg_backup(php_bin: Path, app_dir: Path, env_file: Path, backup_dir: Path, timestamp: str) -> Path:
    pg_dump = shutil.which("pg_dump")
    pg_restore = shutil.which("pg_restore")
    if pg_dump is None or pg_restore is None:
        raise DeployError("pg_dump and pg_restore are required for a pre-deploy PostgreSQL backup.")

    database = postgres_config(php_environment(php_bin, app_dir, env_file))
    safe_database_name = re.sub(r"[^A-Za-z0-9_.-]+", "_", database["database"])
    target = backup_dir / f"postgres-{safe_database_name}-{timestamp}.dump"
    descriptor, temporary_name = tempfile.mkstemp(prefix=".postgres-deploy-", dir=backup_dir)
    os.close(descriptor)
    temporary = Path(temporary_name)
    os.chmod(temporary, 0o600)

    environment = {
        "PATH": os.environ.get("PATH", "/usr/bin:/bin"),
        "HOME": "/root",
        "PGSSLMODE": database["sslmode"],
        "PGCONNECT_TIMEOUT": database["connect_timeout"],
        "PGAPPNAME": "oathost-portal-deploy-backup",
    }
    if database["password"]:
        environment["PGPASSWORD"] = database["password"]

    command = [
        pg_dump,
        "--no-password",
        "--format=custom",
        "--file", str(temporary),
        "--port", database["port"],
        "--username", database["username"],
        "--dbname", database["database"],
    ]
    if database["host"]:
        command.extend(["--host", database["host"]])

    try:
        run(command, env=environment, timeout=3600)
        if temporary.stat().st_size == 0:
            raise DeployError("PostgreSQL backup completed with an empty file.")
        run([pg_restore, "--list", str(temporary)], capture=True, timeout=180)
        temporary.replace(target)
        os.chmod(target, 0o600)
    except Exception:
        temporary.unlink(missing_ok=True)
        raise

    return target


def load_previous_manifest(app_dir: Path) -> dict:
    path = app_dir / "EXPORT_MANIFEST.json"
    if not path.is_file():
        return {}

    try:
        manifest = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, json.JSONDecodeError):
        LOG.warning("Previous EXPORT_MANIFEST.json is unreadable; will not remove stale files.")
        return {}

    return manifest if isinstance(manifest, dict) else {}


def stage_dependencies(config: DeployConfig) -> None:
    if config.staging_dir is None or config.package_root is None:
        raise DeployError("Deployment staging directory is missing.")

    run(["chown", "-R", f"{config.site_uid}:{config.site_gid}", str(config.staging_dir)])
    os.chmod(config.staging_dir, 0o750)

    command_prefix = [
        "runuser", "-u", config.site_user, "--", "/usr/bin/env", "-i",
        "HOME=/home/my.oathost.com",
        f"USER={config.site_user}",
        f"LOGNAME={config.site_user}",
        f"PATH={config.php_bin.parent}:/usr/local/bin:/usr/bin:/bin",
        "LANG=C.UTF-8",
        str(config.composer_bin),
    ]
    run(
        command_prefix + ["install", "--no-dev", "--optimize-autoloader", "--no-interaction", "--no-scripts"],
        cwd=config.package_root,
        timeout=3600,
    )
    run(
        command_prefix + ["check-platform-reqs", "--no-dev"],
        cwd=config.package_root,
        timeout=300,
    )


def sync_package(config: DeployConfig) -> None:
    copy_package_to_app(config)


def http_status(url: str) -> int:
    status, _ = make_web_request(url)
    return status


def validate_current_app(config: DeployConfig) -> None:
    if os.geteuid() != 0:
        raise DeployError("Run this deploy script as root; application commands will be run as the site user.")

    if not config.app_dir.is_dir() or config.app_dir.is_symlink():
        raise DeployError(f"Expected a real existing application directory: {config.app_dir}")

    if config.backup_dir.is_symlink():
        raise DeployError(f"Backup directory must not be a symlink: {config.backup_dir}")

    if not (config.app_dir / ".env").is_file():
        raise DeployError(f"Live .env not found: {config.app_dir / '.env'}; deploy script will not create or replace it.")

    if not (config.app_dir / "vendor/autoload.php").is_file():
        raise DeployError("Current vendor/ is missing. Complete the first manual deployment before using this subsequent-deploy script.")

    if not (config.app_dir / "storage").is_dir() or not (config.app_dir / "bootstrap/cache").is_dir():
        raise DeployError("Expected Laravel storage/ and bootstrap/cache/ directories are missing; refusing to reset them.")

    if not config.php_bin.is_file() or not os.access(config.php_bin, os.X_OK):
        raise DeployError(f"PHP 8.3 binary is not executable: {config.php_bin}")

    try:
        user = pwd.getpwnam(config.site_user)
    except KeyError as exception:
        raise DeployError(f"Application user does not exist: {config.site_user}") from exception

    config.site_uid = user.pw_uid
    config.site_gid = user.pw_gid

    php_check = run([str(config.php_bin), "-r", "echo PHP_VERSION, PHP_EOL;"], capture=True)
    if not php_check.stdout.strip().startswith("8.3."):
        raise DeployError(f"Expected PHP 8.3 CLI at {config.php_bin}; found {php_check.stdout.strip()!r}.")

    modules = run([str(config.php_bin), "-m"], capture=True).stdout.splitlines()
    for extension in ("pdo_pgsql", "redis"):
        if extension not in {module.strip() for module in modules}:
            raise DeployError(f"Required PHP extension is missing from {config.php_bin}: {extension}")

    for path in (
        config.app_dir,
        config.app_dir / ".env",
        config.app_dir / "vendor",
        config.app_dir / "storage",
        config.app_dir / "bootstrap/cache",
    ):
        permission = "-r" if path.name == ".env" else "-w"
        result = run(["runuser", "-u", config.site_user, "--", "test", permission, str(path)], check=False)
        if result.returncode != 0:
            raise DeployError(f"Site user {config.site_user} lacks {permission[1:]} access to {path}.")

    config.env_values = php_environment(config.php_bin, config.app_dir, config.app_dir / ".env")

    if config.env_values.get("APP_URL", "").rstrip("/") != "https://my.oathost.com":
        raise DeployError("The live .env APP_URL must be https://my.oathost.com for this deployment.")
    if not config.env_values.get("APP_KEY"):
        raise DeployError("APP_KEY is blank in the live .env; create and back up the key before deploying.")

    if config.env_values.get("APP_DEBUG", "false").lower() in {"true", "1", "yes", "on"}:
        raise DeployError("APP_DEBUG must be false in the live .env.")

    if config.env_values.get("DB_CONNECTION") != "pgsql":
        raise DeployError("DB_CONNECTION in the live .env must be pgsql.")


def app_command(config: DeployConfig, *arguments: str, check: bool = True, capture: bool = True) -> subprocess.CompletedProcess:
    command = [
        "runuser", "-u", config.site_user, "--", "/usr/bin/env", "-i",
        "HOME=/home/my.oathost.com",
        f"USER={config.site_user}",
        f"LOGNAME={config.site_user}",
        f"PATH={config.php_bin.parent}:/usr/local/bin:/usr/bin:/bin",
        "LANG=C.UTF-8",
        str(config.php_bin), "artisan", *arguments,
    ]
    return run(command, cwd=config.app_dir, capture=capture, check=check, timeout=1800)


def snapshot_file(config: DeployConfig, target: Path) -> Path | None:
    if target.is_symlink():
        raise DeployError(f"Refusing to overwrite a symlink in the application tree: {target}")

    if not target.exists():
        config.mutations.append((target, None))
        return None

    if not target.is_file():
        raise DeployError(f"Package file conflicts with a non-file application path: {target}")

    if config.staging_dir is None:
        raise DeployError("Internal deployment staging directory is missing.")

    backup = config.staging_dir / ".rollback" / target.relative_to(config.app_dir)
    backup.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
    shutil.copy2(target, backup)
    config.mutations.append((target, backup))
    return backup


def set_owner(path: Path, config: DeployConfig) -> None:
    os.chown(path, config.site_uid, config.site_gid, follow_symlinks=False)


def ensure_app_parent(config: DeployConfig, parent: Path) -> None:
    relative = parent.relative_to(config.app_dir)
    current = config.app_dir

    for part in relative.parts:
        current = current / part

        if current.is_symlink():
            raise DeployError(f"Refusing to write through a symlink in the app tree: {current}")

        if current.exists():
            if not current.is_dir():
                raise DeployError(f"Expected a directory in app tree: {current}")
            continue

        current.mkdir(mode=0o750)
        set_owner(current, config)
        config.created_directories.append(current)


def safe_app_target(config: DeployConfig, relative_path: str) -> tuple[PurePosixPath, Path]:
    relative = safe_relative_path(relative_path)
    current = config.app_dir

    for part in relative.parts[:-1]:
        current = current / part
        if current.is_symlink():
            raise DeployError(f"Package path crosses an application symlink: {current}")

    target = config.app_dir.joinpath(*relative.parts)
    resolved_parent = target.parent.resolve()

    if resolved_parent != config.app_dir.resolve() and config.app_dir.resolve() not in resolved_parent.parents:
        raise DeployError(f"Package path escapes the application root: {relative_path}")

    return relative, target


def copy_package_to_app(config: DeployConfig) -> None:
    if config.package_root is None:
        raise DeployError("The package was not staged.")

    previous_manifest_path = config.app_dir / "EXPORT_MANIFEST.json"
    try:
        old_manifest = json.loads(previous_manifest_path.read_text(encoding="utf-8")) if previous_manifest_path.is_file() else {}
    except (OSError, json.JSONDecodeError):
        old_manifest = {}
        config.warnings.append("Could not read the previous export manifest; no stale package files will be removed.")

    old_entries = {
        entry.get("path"): entry
        for entry in old_manifest.get("files", [])
        if isinstance(entry, dict) and isinstance(entry.get("path"), str)
    }
    new_entries = {
        entry["path"]: entry
        for entry in config.manifest.get("files", [])
        if isinstance(entry, dict) and isinstance(entry.get("path"), str)
    }

    for relative_name, old_entry in old_entries.items():
        if relative_name in new_entries:
            continue

        relative = safe_relative_path(relative_name)
        if is_preserved(relative) or is_protected_file(relative) or is_migration(relative):
            continue

        relative, target = safe_app_target(config, relative_name)
        if not target.is_file() or target.is_symlink():
            continue

        if sha256_file(target) != old_entry.get("sha256"):
            config.warnings.append(f"Leaving locally modified stale file untouched: {relative_name}")
            continue

        snapshot_file(config, target)
        target.unlink()
        config.code_changed = True

    for relative_name in new_entries:
        relative = safe_relative_path(relative_name)

        if is_preserved(relative):
            continue

        relative, target = safe_app_target(config, relative_name)
        source = config.package_root.joinpath(*PurePosixPath(relative_name).parts)

        if not source.is_file():
            raise DeployError(f"Staged package file is missing: {relative_name}")

        if target.is_file() and not target.is_symlink() and sha256_file(target) == sha256_file(source):
            continue

        ensure_app_parent(config, target.parent)
        snapshot_file(config, target)
        shutil.copy2(source, target)
        set_owner(target, config)
        config.code_changed = True

    package_vendor = config.package_root / "vendor"
    if not package_vendor.is_dir():
        raise DeployError("Composer did not create vendor/ in staging.")

    live_vendor = config.app_dir / "vendor"
    staged_vendor = config.app_dir / ".vendor-new"
    old_vendor = config.app_dir / f".vendor-previous-{config.timestamp}"

    if old_vendor.exists() or old_vendor.is_symlink():
        raise DeployError(f"Vendor rollback path already exists; preserve and inspect it first: {old_vendor}")

    if staged_vendor.exists() or staged_vendor.is_symlink():
        if staged_vendor.is_dir() and not staged_vendor.is_symlink():
            shutil.rmtree(staged_vendor)
        else:
            staged_vendor.unlink()

    try:
        shutil.copytree(package_vendor, staged_vendor, symlinks=False)
        run(["chown", "-R", f"{config.site_uid}:{config.site_gid}", str(staged_vendor)])
        set_owner(staged_vendor, config)
    except Exception:
        shutil.rmtree(staged_vendor, ignore_errors=True)
        raise

    try:
        if live_vendor.exists() or live_vendor.is_symlink():
            if live_vendor.is_symlink() or not live_vendor.is_dir():
                raise DeployError("Live vendor path is not a real directory; refusing to replace it.")
            os.replace(live_vendor, old_vendor)

        os.replace(staged_vendor, live_vendor)
    except Exception:
        if old_vendor.exists() and not live_vendor.exists():
            os.replace(old_vendor, live_vendor)
        shutil.rmtree(staged_vendor, ignore_errors=True)
        raise

    config.mutations.append((live_vendor, old_vendor if old_vendor.exists() else None))
    config.code_changed = True
    config.vendor_backup = old_vendor if old_vendor.exists() else None

    manifest_source = config.package_root / "EXPORT_MANIFEST.json"
    manifest_target = config.app_dir / "EXPORT_MANIFEST.json"
    snapshot_file(config, manifest_target)
    shutil.copy2(manifest_source, manifest_target)
    set_owner(manifest_target, config)

def rollback_mutations(config: DeployConfig) -> None:
    for target, backup in reversed(config.mutations):
        if target.is_dir() and not target.is_symlink():
            shutil.rmtree(target, ignore_errors=True)
        elif target.exists() or target.is_symlink():
            target.unlink(missing_ok=True)

        if backup is not None and backup.exists():
            target.parent.mkdir(mode=0o750, parents=True, exist_ok=True)
            if backup.is_dir() and not backup.is_symlink() and backup.parent == config.app_dir:
                os.replace(backup, target)
            elif backup.is_dir() and not backup.is_symlink():
                shutil.copytree(backup, target)
            else:
                shutil.copy2(backup, target)
                set_owner(target, config)

    for directory in sorted(config.created_directories, key=lambda path: len(path.parts), reverse=True):
        try:
            directory.rmdir()
        except OSError:
            pass

    config.mutations.clear()
    config.created_directories.clear()
    config.code_changed = False
    config.vendor_backup = None


def verify_env_unchanged(config: DeployConfig) -> None:
    current_hash = sha256_file(config.app_dir / ".env")
    if current_hash != config.env_hash_before:
        raise DeployError("The live .env changed during deployment; restore it from the protected env backup before continuing.")


def make_web_request(url: str, timeout: int = 12) -> tuple[int, str]:
    request = urllib.request.Request(url, headers={"User-Agent": "oathost-portal-deploy"})
    try:
        with urllib.request.urlopen(request, timeout=timeout) as response:
            return response.status, response.read(256).decode("utf-8", errors="replace")
    except urllib.error.HTTPError as exception:
        return exception.code, exception.read(256).decode("utf-8", errors="replace")
    except (urllib.error.URLError, TimeoutError, OSError) as exception:
        raise DeployError(f"Health request failed for {url}: {exception}") from exception


def confirm(config: DeployConfig) -> None:
    if config.dry_run or config.assume_yes:
        return

    try:
        answer = input("Type DEPLOY to proceed with backup, code update and migrations: ").strip()
    except EOFError:
        answer = ""

    if answer != "DEPLOY":
        raise DeployError("Deployment cancelled before changes were made.")


def parse_args(argv: list[str]) -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description="Safely deploy Oathost Portal from a ZIP in the CyberPanel deploy directory."
    )
    parser.add_argument("--archive", type=Path, help="ZIP path; default is oathost-portal-prod.zip beside this script.")
    parser.add_argument("--app-dir", type=Path, default=APP_DIR_DEFAULT, help="Existing Laravel app root.")
    parser.add_argument("--site-user", default=SITE_USER_DEFAULT, help="Unix account that owns and runs the website.")
    parser.add_argument("--php-bin", type=Path, default=PHP_BIN_DEFAULT, help="PHP CLI binary matching CyberPanel.")
    parser.add_argument("--backup-dir", type=Path, help="Protected backup directory; default is deploy/backups.")
    parser.add_argument("--health-url", default=HEALTH_URL_DEFAULT, help="HTTP check after deploy.")
    parser.add_argument("--dry-run", action="store_true", help="Validate ZIP/environment and print plan without changing files or DB.")
    parser.add_argument("--yes", action="store_true", help="Skip the final typed DEPLOY confirmation.")
    parser.add_argument("--keep-staging", action="store_true", help="Keep staging and rollback scratch files for inspection.")
    parser.add_argument("--verbose", action="store_true", help="Show detailed deployment logging.")
    return parser.parse_args(argv)


def main(argv: list[str] | None = None) -> int:
    arguments = parse_args(argv or sys.argv[1:])
    logging.basicConfig(
        level=logging.DEBUG if arguments.verbose else logging.INFO,
        format="%(levelname)s: %(message)s",
    )

    deploy_dir = Path(__file__).resolve().parent
    archive = (arguments.archive or deploy_dir / "oathost-portal-prod.zip").resolve()
    app_dir = arguments.app_dir.resolve()
    backup_dir = (arguments.backup_dir or deploy_dir / "backups").resolve()
    staging_dir: Path | None = None
    config: DeployConfig | None = None
    migration_started = False
    maintenance_enabled = False

    try:
        if os.geteuid() != 0:
            raise DeployError("Run this deploy script as root; it runs Composer and Artisan as the site user.")

        site_account = pwd.getpwnam(arguments.site_user)
        php_bin = arguments.php_bin.resolve()
        if not php_bin.is_file() or not os.access(php_bin, os.X_OK):
            raise DeployError(f"PHP CLI binary not found or not executable: {php_bin}")

        if not app_dir.is_dir() or app_dir.is_symlink():
            raise DeployError(f"Expected an existing real Laravel app directory: {app_dir}")

        env_file = app_dir / ".env"
        if not env_file.is_file():
            raise DeployError(f"Live .env is missing: {env_file}; deployment will never create or overwrite it.")

        if not (app_dir / "vendor/autoload.php").is_file():
            raise DeployError("The current app has no vendor/autoload.php; finish the first manual deployment first.")

        if not (app_dir / "storage").is_dir() or not (app_dir / "bootstrap/cache").is_dir():
            raise DeployError("Laravel storage/ or bootstrap/cache/ is missing; the script will not reset these directories.")

        php_version = run([str(php_bin), "-r", "echo PHP_VERSION;"], capture=True).stdout.strip()
        if not php_version.startswith("8.3."):
            raise DeployError(f"Expected the configured PHP 8.3 CLI; found PHP {php_version} at {php_bin}.")

        helpers = php_environment(php_bin, app_dir, env_file)
        if helpers.get("APP_URL", "").rstrip("/") != "https://my.oathost.com":
            raise DeployError("The current .env APP_URL is not https://my.oathost.com.")
        if helpers.get("APP_DEBUG", "false").lower() in {"true", "1", "yes", "on"}:
            raise DeployError("APP_DEBUG must be false before deploying to the production vhost.")
        if helpers.get("DB_CONNECTION") != "pgsql":
            raise DeployError("DB_CONNECTION must be pgsql for this app.")

        composer_bin = shutil.which("composer")
        if composer_bin is None:
            raise DeployError("Composer is not available in PATH.")

        manifest = validate_archive(archive)
        timestamp = datetime.now().strftime("%Y%m%d-%H%M%S")+f"-{os.getpid()}"
        if backup_dir == app_dir or app_dir in backup_dir.parents:
            raise DeployError("Backups must be outside the application directory.")

        config = DeployConfig(
            deploy_dir=deploy_dir,
            archive=archive,
            app_dir=app_dir,
            site_user=arguments.site_user,
            php_bin=php_bin,
            composer_bin=Path(composer_bin),
            backup_dir=backup_dir,
            health_url=arguments.health_url,
            dry_run=arguments.dry_run,
            assume_yes=arguments.yes,
            keep_staging=arguments.keep_staging,
            site_uid=site_account.pw_uid,
            site_gid=site_account.pw_gid,
            manifest=manifest,
            timestamp=timestamp,
            env_values=helpers,
        )
        config.release_id = str(manifest.get("source_revision") or archive.stem)
        validate_current_app(config)
        LOG.info("Deploy directory: %s", deploy_dir)
        LOG.info("ZIP archive: %s", archive)
        LOG.info("Application root: %s", app_dir)
        LOG.info("Site user: %s (%s:%s)", arguments.site_user, site_account.pw_uid, site_account.pw_gid)
        LOG.info("PHP: %s", php_version)
        LOG.info("ZIP excludes .env and storage; deployment preserves the live .env/storage and creates protected backups.")

        validate_pg_dump(php_bin, app_dir, env_file)

        if arguments.dry_run:
            LOG.info("Dry run passed. PostgreSQL client tools and DB settings are present; no DB connection or application changes were made.")
            return 0

        confirm(config)
        config.env_hash_before = sha256_file(env_file)
        config.env_backup = backup_env_file(env_file, backup_dir, timestamp)
        config.code_backup = backup_code_tree(app_dir, backup_dir, timestamp)
        config.database_backup = create_pg_backup(php_bin, app_dir, env_file, backup_dir, timestamp)
        LOG.info("Protected environment backup: %s", config.env_backup)
        LOG.info("Protected code backup: %s", config.code_backup)
        LOG.info("Protected PostgreSQL dump: %s", config.database_backup)

        staging_dir = Path(tempfile.mkdtemp(prefix=".oathost-deploy-", dir=deploy_dir))
        os.chmod(staging_dir, 0o700)
        config.staging_dir = staging_dir
        extract_archive(archive, staging_dir)
        config.package_root = staging_dir
        config.old_manifest = load_previous_manifest(app_dir)
        stage_dependencies(config)

        app_command(config, "config:clear")
        app_command(config, "migrate:status")
        app_command(config, "down", "--retry=60")
        maintenance_enabled = True
        config.maintenance_enabled = True

        sync_package(config)
        app_command(config, "optimize:clear")
        app_command(config, "package:discover", "--ansi")
        app_command(config, "migrate:status")

        migration_started = True
        config.migrations_started = True
        app_command(config, "migrate", "--force")
        app_command(config, "optimize")
        app_command(config, "queue:restart")
        app_command(config, "up")
        maintenance_enabled = False
        config.maintenance_enabled = False
        verify_env_unchanged(config)

        login_status = http_status(config.health_url)
        if login_status != 200:
            app_command(config, "down", "--retry=60")
            maintenance_enabled = True
            raise DeployError(f"Post-deploy login health check returned HTTP {login_status}; app left in maintenance mode.")

        up_url = "https://my.oathost.com/up"
        up_status = http_status(up_url)
        if up_status != 200:
            app_command(config, "down", "--retry=60")
            maintenance_enabled = True
            raise DeployError(f"Post-deploy /up check returned HTTP {up_status}; app left in maintenance mode.")

        LOG.info("Deployment succeeded. The database backup is retained at %s", config.database_backup)
        if config.vendor_backup is not None and config.vendor_backup.exists():
            try:
                shutil.rmtree(config.vendor_backup)
                config.vendor_backup = None
            except OSError as cleanup_exception:
                LOG.warning("Old vendor directory remains at %s: %s", config.vendor_backup, cleanup_exception)
        return 0
    except Exception as exception:
        LOG.error("Deployment failed: %s", exception)

        if config is not None and not migration_started and config.mutations:
            try:
                rollback_mutations(config)
                app_command(config, "optimize:clear")
                app_command(config, "package:discover", "--ansi")
                app_command(config, "optimize")
                LOG.warning("Application code changes were restored; the database was not changed.")
            except Exception as rollback_exception:
                LOG.error("Code rollback failed: %s", rollback_exception)

        if config is not None and maintenance_enabled and not migration_started:
            try:
                app_command(config, "up")
                LOG.info("Application was brought out of maintenance mode after the pre-migration failure.")
            except Exception as maintenance_exception:
                LOG.error("Could not clear maintenance mode: %s", maintenance_exception)

        if migration_started:
            if not maintenance_enabled and config is not None:
                try:
                    app_command(config, "down", "--retry=60")
                    maintenance_enabled = True
                except Exception as maintenance_exception:
                    LOG.error("Could not re-enable maintenance mode after failure: %s", maintenance_exception)
            LOG.error("Migrations were started; no automatic database rollback was attempted. Backups are retained under %s", backup_dir)

        return 1
    finally:
        if staging_dir is not None and staging_dir.exists() and not arguments.keep_staging:
            shutil.rmtree(staging_dir, ignore_errors=True)


if __name__ == "__main__":
    raise SystemExit(main())
