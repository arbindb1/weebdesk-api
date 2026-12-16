<?php

namespace App\Enums;

enum LeagueTier: int
{
    case Bronze = 1;
    case Silver = 2;
    case Gold = 3;
    case Platinum = 4;
    case Diamond = 5;
    case Monarch = 6;

    public function key(): string
    {
        return strtolower($this->name);
    }

    public function label(): string
    {
        return $this === self::Monarch ? 'Monarch League' : $this->name.' Guild';
    }

    /** @return array{level:int, key:string, name:string} */
    public function toArray(): array
    {
        return ['level' => $this->value, 'key' => $this->key(), 'name' => $this->label()];
    }

    /** The tier $steps away, held inside Bronze..Monarch. */
    public function shift(int $steps): self
    {
        return self::from(max(self::Bronze->value, min(self::Monarch->value, $this->value + $steps)));
    }
}
