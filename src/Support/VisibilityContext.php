<?php

namespace KolayBi\ActivityLog\Support;

final readonly class VisibilityContext
{
    private function __construct(
        private ?array $morphClasses,
    ) {}

    public function intersect(self $other): self
    {
        if (null === $this->morphClasses) {
            return $other;
        }

        if (null === $other->morphClasses) {
            return $this;
        }

        return new self(array_values(array_intersect($this->morphClasses, $other->morphClasses)));
    }

    public function allows(?string $morphClass): bool
    {
        if (null === $morphClass) {
            return false;
        }

        return null === $this->morphClasses || in_array($morphClass, $this->morphClasses, true);
    }

    public static function unrestricted(): self
    {
        return new self(null);
    }

    public static function forMorphClasses(array $morphClasses): self
    {
        return new self(array_values($morphClasses));
    }
}
