<?php

namespace App\Services\Store;

use App\Models\User;
use DomainException;
use Illuminate\Support\Str;

class PortalCart
{
    public const MAX_LINES = 20;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function lines(User $user): array
    {
        $lines = session($this->key($user), []);

        if (! is_array($lines)) {
            return [];
        }

        return array_values(array_filter($lines, static fn (mixed $line): bool => is_array($line) && isset($line['line_id'], $line['product_id'])));
    }

    /**
     * @param  array<string, mixed>  $line
     */
    public function add(User $user, array $line): string
    {
        $lines = $this->lines($user);

        if (count($lines) >= self::MAX_LINES) {
            throw new DomainException('Your cart can contain at most '.self::MAX_LINES.' items.');
        }

        $lineId = (string) Str::uuid();
        $lines[] = ['line_id' => $lineId, ...$line];
        session()->put($this->key($user), $lines);

        return $lineId;
    }

    public function remove(User $user, string $lineId): bool
    {
        $lines = $this->lines($user);
        $remaining = array_values(array_filter(
            $lines,
            static fn (array $line): bool => (string) $line['line_id'] !== $lineId,
        ));

        if (count($remaining) === count($lines)) {
            return false;
        }

        session()->put($this->key($user), $remaining);

        return true;
    }

    public function clear(User $user): void
    {
        session()->forget($this->key($user));
    }

    public function count(User $user): int
    {
        return count($this->lines($user));
    }

    private function key(User $user): string
    {
        return 'portal.cart.'.$user->getKey();
    }
}
