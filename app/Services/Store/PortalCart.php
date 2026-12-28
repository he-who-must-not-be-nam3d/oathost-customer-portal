<?php

namespace App\Services\Store;

use App\Models\User;
use DomainException;
use Illuminate\Support\Str;

class PortalCart
{
    public const MAX_LINES = 20;

    private const LINES_KEY = 'portal.cart.lines';

    private const NAMESERVERS_KEY = 'portal.cart.nameservers';

    /**
     * @return array<int, array<string, mixed>>
     */
    public function lines(?User $user = null): array
    {
        if ($user !== null) {
            $this->migrateLegacyLines($user);
        }

        $lines = session(self::LINES_KEY, []);

        if (! is_array($lines)) {
            return [];
        }

        return array_values(array_filter($lines, static fn (mixed $line): bool => is_array($line)
            && isset($line['line_id'])
            && (isset($line['product_id']) || ($line['type'] ?? null) === 'domain')));
    }

    /**
     * @param  array<string, mixed>  $line
     */
    public function add(?User $user, array $line): string
    {
        $lines = $this->lines($user);

        $isDomainOnlyLine = ($line['type'] ?? null) === 'domain';
        $hasDomainOnlyLines = collect($lines)->contains(static fn (array $existing): bool => ($existing['type'] ?? null) === 'domain');

        if ($lines !== [] && $isDomainOnlyLine !== $hasDomainOnlyLines) {
            throw new DomainException('Standalone domain orders must be checked out separately from hosting plans.');
        }

        if (count($lines) >= self::MAX_LINES) {
            throw new DomainException('Your cart can contain at most '.self::MAX_LINES.' items.');
        }

        $lineId = (string) Str::uuid();
        $lines[] = ['line_id' => $lineId, ...$line];
        session()->put(self::LINES_KEY, $lines);

        return $lineId;
    }

    public function remove(?User $user, string $lineId): bool
    {
        $lines = $this->lines($user);
        $remaining = array_values(array_filter(
            $lines,
            static fn (array $line): bool => (string) $line['line_id'] !== $lineId,
        ));

        if (count($remaining) === count($lines)) {
            return false;
        }

        session()->put(self::LINES_KEY, $remaining);

        if ($remaining === []) {
            session()->forget(self::NAMESERVERS_KEY);
        }

        return true;
    }

    public function clear(?User $user = null): void
    {
        session()->forget([self::LINES_KEY, self::NAMESERVERS_KEY]);

        if ($user !== null) {
            session()->forget($this->legacyKey($user));
        }
    }

    /**
     * @param  array<int, string>  $nameservers
     */
    public function setNameservers(?User $user, array $nameservers): void
    {
        if ($nameservers === []) {
            session()->forget(self::NAMESERVERS_KEY);

            return;
        }

        session()->put(self::NAMESERVERS_KEY, array_values($nameservers));
    }

    /**
     * @return array<int, string>
     */
    public function nameservers(?User $user = null): array
    {
        $nameservers = session(self::NAMESERVERS_KEY, []);

        if (! is_array($nameservers)) {
            return [];
        }

        return array_values(array_filter($nameservers, static fn (mixed $nameserver): bool => is_string($nameserver) && $nameserver !== ''));
    }

    public function count(?User $user = null): int
    {
        return count($this->lines($user));
    }

    private function migrateLegacyLines(User $user): void
    {
        $legacyKey = $this->legacyKey($user);
        $legacyLines = session($legacyKey, []);

        if (! is_array($legacyLines) || $legacyLines === []) {
            return;
        }

        $currentLines = session(self::LINES_KEY, []);
        $currentLines = is_array($currentLines) ? $currentLines : [];
        $merged = [];
        $seenLineIds = [];

        foreach ([...$currentLines, ...$legacyLines] as $line) {
            if (! is_array($line)
                || ! isset($line['line_id'])
                || (! isset($line['product_id']) && ($line['type'] ?? null) !== 'domain')) {
                continue;
            }

            $lineId = (string) $line['line_id'];

            if (isset($seenLineIds[$lineId])) {
                continue;
            }

            $seenLineIds[$lineId] = true;
            $merged[] = $line;
        }

        session()->put(self::LINES_KEY, array_slice($merged, 0, self::MAX_LINES));

        $overflow = array_slice($merged, self::MAX_LINES);

        if ($overflow === []) {
            session()->forget($legacyKey);

            return;
        }

        session()->put($legacyKey, $overflow);
    }

    private function legacyKey(User $user): string
    {
        return 'portal.cart.'.$user->getKey();
    }
}
