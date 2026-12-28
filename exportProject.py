#!/usr/bin/env python3
"""Create a clean, deployable ZIP of the Oathost Laravel portal.

The export is non-destructive, includes the already-built Vite assets, and
excludes local secrets, dependency directories, and runtime cache/log contents.
The archive is written outside the project tree and verified before publishing.
"""

from __future__ import annotations

import argparse
import fnmatch
import hashlib
import json
import logging
import os
import shutil
import subprocess
import sys
import tempfile
import zipfile
from datetime import datetime
from pathlib import Path

LOG = logging.getLogger("exportProject")

PRUNED_DIR_NAMES = {
    ".git",
    ".hg",
    ".svn",
    ".idea",
    ".vscode",
    ".phpunit.cache",
    ".pytest_cache",
    ".mypy_cache",
    ".ruff_cache",
    "__pycache__",
    "node_modules",
    "vendor",
    "tests",
    "benchmarks",
    ".venv",
    "venv",
    "coverage",
    "htmlcov",
}

RUNTIME_DIRS = {
    Path("bootstrap/cache"),
    Path("storage/framework/cache"),
    Path("storage/framework/sessions"),
    Path("storage/framework/views"),
    Path("storage/framework/testing"),
    Path("storage/logs"),
    Path("storage/app/private"),
    Path("storage/app/public"),
}

EXCLUDED_FILE_PATTERNS = (
    "*.log",
    "*.tmp",
    "*.temp",
    "*.swp",
    "*.swo",
    "*.bak",
    "*.orig",
    "*.rej",
    "*.sqlite",
    "*.sqlite3",
    "*.sqlite-*",
    "*.sql",
    "*.sql.gz",
    "*.dump",
    "*.zip",
    "*.tar",
    "*.tar.gz",
    "*.tgz",
    "*.7z",
    "*.rar",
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
    ".netrc",
    ".pgpass",
    ".npmrc",
    ".my.cnf",
    "auth.json",
    "credentials.json",
    "secrets.json",
    "secret.json",
    "*.secret",
    "*.secrets",
    ".phpunit.result.cache",
    "EXPORT_MANIFEST.json",
)

REQUIRED_FILES = (
    "artisan",
    "composer.json",
    "composer.lock",
    "package.json",
    "package-lock.json",
    ".env.example",
    "public/index.php",
    "public/build/manifest.json",
    "public/images/oathost-logo.png",
)

ROOT_EXPORT_ONLY_FILES = {"exportProject.py", "deployProject.py", "EXPORT_MANIFEST.json"}


def configure_logging(verbose: bool = False) -> None:
    logging.basicConfig(
        level=logging.DEBUG if verbose else logging.INFO,
        format="%(levelname)s: %(message)s",
    )


def is_environment_secret(name: str) -> bool:
    if name == ".env.example":
        return False

    return name == ".env" or name.startswith(".env.")


def is_runtime_file(relative_path: Path, name: str) -> bool:
    if name == ".gitignore":
        return False

    return any(relative_path == directory or directory in relative_path.parents for directory in RUNTIME_DIRS)


def is_excluded_file(relative_path: Path, name: str) -> bool:
    if is_environment_secret(name):
        return True

    if len(relative_path.parts) == 1 and name in ROOT_EXPORT_ONLY_FILES:
        return True

    if is_runtime_file(relative_path, name):
        return True

    return any(fnmatch.fnmatch(name, pattern) for pattern in EXCLUDED_FILE_PATTERNS)


def collect_files(root: Path, output_dir: Path) -> tuple[list[Path], int, int]:
    included: list[Path] = []
    skipped_files = 0
    pruned_directories = 0

    for directory_name, directory_names, file_names in os.walk(root, topdown=True, followlinks=False):
        current = Path(directory_name)
        relative_directory = current.relative_to(root)
        retained_directories: list[str] = []

        for name in sorted(directory_names):
            path = current / name
            relative_path = relative_directory / name

            if name in PRUNED_DIR_NAMES or path.is_symlink() or output_dir == path or output_dir in path.parents:
                pruned_directories += 1
                continue

            retained_directories.append(name)

        directory_names[:] = retained_directories

        for name in sorted(file_names):
            path = current / name
            relative_path = relative_directory / name

            if path.is_symlink() or path == output_dir or output_dir in path.parents or is_excluded_file(relative_path, name):
                skipped_files += 1
                continue

            included.append(path)

    return included, skipped_files, pruned_directories


def validate_project(root: Path) -> list[str]:
    problems = [f"Required deployment file is missing: {relative}" for relative in REQUIRED_FILES if not (root / relative).is_file()]

    manifest_path = root / "public/build/manifest.json"
    if manifest_path.is_file():
        try:
            manifest = json.loads(manifest_path.read_text(encoding="utf-8"))
        except (OSError, json.JSONDecodeError) as error:
            problems.append(f"Vite manifest cannot be read: {error}")
        else:
            for entry in manifest.values():
                assets = [entry.get("file"), *entry.get("css", []), *entry.get("assets", [])]
                for asset in filter(None, assets):
                    if not (root / "public/build" / asset).is_file():
                        problems.append(f"Vite manifest references a missing asset: public/build/{asset}")

    if (root / ".env").exists():
        LOG.info("Local .env exists and will be excluded; only .env.example is packaged.")

    return problems


def file_hash(path: Path) -> str:
    digest = hashlib.sha256()

    with path.open("rb") as handle:
        for chunk in iter(lambda: handle.read(1024 * 1024), b""):
            digest.update(chunk)

    return digest.hexdigest()


def source_revision(root: Path) -> tuple[str, bool]:
    revision = "unknown"
    dirty = False

    try:
        commit = subprocess.run(
            ["git", "rev-parse", "--short", "HEAD"],
            cwd=root,
            capture_output=True,
            text=True,
            check=False,
            timeout=5,
        )
        if commit.returncode == 0 and commit.stdout.strip():
            revision = commit.stdout.strip()

        status = subprocess.run(
            ["git", "status", "--porcelain"],
            cwd=root,
            capture_output=True,
            text=True,
            check=False,
            timeout=5,
        )
        dirty = status.returncode == 0 and bool(status.stdout.strip())
    except (OSError, subprocess.SubprocessError):
        pass

    return revision, dirty


def make_manifest(root: Path, files: list[Path], skipped_files: int, pruned_directories: int) -> dict:
    revision, working_tree_dirty = source_revision(root)

    return {
        "project_name": root.name,
        "source_revision": revision,
        "working_tree_dirty": working_tree_dirty,
        "created_at": datetime.now().astimezone().isoformat(timespec="seconds"),
        "files_included": len(files),
        "files_skipped": skipped_files,
        "directories_pruned": pruned_directories,
        "includes_built_vite_assets": True,
        "excludes_vendor_and_node_modules": True,
        "files": [
            {
                "path": path.relative_to(root).as_posix(),
                "size": path.stat().st_size,
                "sha256": file_hash(path),
            }
            for path in files
        ],
    }


def write_archive(root: Path, files: list[Path], manifest: dict, destination: Path) -> None:
    destination.parent.mkdir(parents=True, exist_ok=True)
    descriptor, temporary_name = tempfile.mkstemp(
        prefix=f"{destination.stem}-",
        suffix=".zip.partial",
        dir=destination.parent,
    )
    os.close(descriptor)
    temporary_path = Path(temporary_name)

    try:
        with zipfile.ZipFile(temporary_path, "w", compression=zipfile.ZIP_DEFLATED, allowZip64=True) as archive:
            for path in files:
                relative_name = path.relative_to(root).as_posix()
                info = zipfile.ZipInfo.from_file(path, relative_name)
                info.compress_type = zipfile.ZIP_DEFLATED

                with path.open("rb") as source:
                    archive.writestr(info, source.read())

            archive.writestr("EXPORT_MANIFEST.json", json.dumps(manifest, indent=2, sort_keys=True).encode("utf-8"))

        with zipfile.ZipFile(temporary_path, "r") as archive:
            broken_file = archive.testzip()
            if broken_file:
                raise RuntimeError(f"ZIP integrity check failed at {broken_file}")

            names = set(archive.namelist())
            if any(name == ".env" or name.startswith(".env.") and name != ".env.example" for name in names):
                raise RuntimeError("An environment secret file was found in the archive.")

        temporary_path.replace(destination)
    except Exception:
        temporary_path.unlink(missing_ok=True)
        raise


def parse_arguments(argv: list[str]) -> argparse.Namespace:
    parser = argparse.ArgumentParser(description="Export Oathost Portal as a clean production ZIP.")
    parser.add_argument(
        "--output-dir",
        type=Path,
        default=None,
        help="Destination folder. Default: ../Deploy/oathost-deploy",
    )
    parser.add_argument(
        "--archive-name",
        default="oathost-portal-prod.zip",
        help="ZIP filename (default: oathost-portal-prod.zip).",
    )
    parser.add_argument("--yes", action="store_true", help="Replace an existing archive without prompting.")
    parser.add_argument("--dry-run", action="store_true", help="Validate and report without writing the ZIP.")
    parser.add_argument("--verbose", action="store_true", help="Show detailed export logging.")

    return parser.parse_args(argv)


def main(argv: list[str] | None = None) -> int:
    arguments = parse_arguments(argv or sys.argv[1:])
    configure_logging(arguments.verbose)
    root = Path(__file__).resolve().parent
    output_directory = (arguments.output_dir or root.parent / "Deploy" / "oathost-deploy").resolve()

    LOG.info("Project root: %s", root)
    LOG.info("Output directory: %s", output_directory)

    if output_directory == root or root in output_directory.parents:
        LOG.error("Output directory must be outside the project tree: %s", output_directory)
        return 2

    if Path(arguments.archive_name).name != arguments.archive_name or not arguments.archive_name.endswith(".zip"):
        LOG.error("Archive name must be a plain .zip filename without directories.")
        return 2

    problems = validate_project(root)
    if problems:
        for problem in problems:
            LOG.error(problem)
        LOG.error("Export aborted; build frontend assets with npm run build and fix missing files first.")
        return 2

    files, skipped_files, pruned_directories = collect_files(root, output_directory)
    included_names = {path.relative_to(root).as_posix() for path in files}

    for required_file in REQUIRED_FILES:
        if required_file not in included_names:
            LOG.error("Required deployment file was excluded unexpectedly: %s", required_file)
            return 2

    archive_path = output_directory / arguments.archive_name
    revision, dirty = source_revision(root)
    LOG.info("Source revision: %s%s", revision, " (working tree has uncommitted changes)" if dirty else "")
    LOG.info("Files included: %d; files excluded: %d; directories pruned: %d", len(files), skipped_files, pruned_directories)
    LOG.info("Built public/build assets: included")
    LOG.info("vendor/ and node_modules/: excluded (install Composer dependencies on the VPS)")
    LOG.info("Archive: %s", archive_path)

    if arguments.dry_run:
        LOG.info("Dry run complete; no archive was written.")
        return 0

    if archive_path.exists() and not arguments.yes:
        try:
            confirmation = input(f"Replace existing archive {archive_path.name}? [y/N] ").strip().lower()
        except EOFError:
            confirmation = ""

        if confirmation not in {"y", "yes"}:
            LOG.info("Export cancelled.")
            return 0

    try:
        manifest = make_manifest(root, files, skipped_files, pruned_directories)
        write_archive(root, files, manifest, archive_path)
    except (OSError, RuntimeError, zipfile.BadZipFile) as error:
        LOG.error("Could not create verified ZIP: %s", error)
        return 1

    deploy_script = root / "deployProject.py"

    if deploy_script.is_file():
        deploy_script_copy = output_directory / "deployProject.py"
        shutil.copy2(deploy_script, deploy_script_copy)
        os.chmod(deploy_script_copy, 0o755)
        LOG.info("Deploy script copied beside ZIP: %s", deploy_script_copy)

    LOG.info("Verified ZIP created: %s (%.2f MiB)", archive_path, archive_path.stat().st_size / (1024 * 1024))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
