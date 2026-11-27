<?php
declare(strict_types=1);

namespace Advent;

/** Reproduzierbarer Zufall aus dem Seed eines Kalenders: gleiche Eingabe, gleiches Ergebnis auf jedem Gerät. */
final class Rng
{
    private int $counter = 0;

    public function __construct(private readonly string $seed)
    {
    }

    public function int(int $min, int $max): int
    {
        $n = hexdec(substr(hash('sha256', $this->seed . ':' . $this->counter++), 0, 12));
        return $min + (int) ($n % ($max - $min + 1));
    }

    /**
     * @template T
     * @param list<T> $items
     * @return list<T>
     */
    public function shuffle(array $items): array
    {
        $items = array_values($items);
        for ($i = count($items) - 1; $i > 0; $i--) {
            $j = $this->int(0, $i);
            [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
        }
        return $items;
    }

    /**
     * @template T
     * @param list<T> $items
     * @return T
     */
    public function pick(array $items): mixed
    {
        return $items[$this->int(0, count($items) - 1)];
    }
}
