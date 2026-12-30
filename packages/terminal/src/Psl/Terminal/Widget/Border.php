<?php

declare(strict_types=1);

namespace Psl\Terminal\Widget;

use Psl\Ansi\ControlSequenceIntroducer;

use function array_values;

/**
 * A value object representing a border configuration.
 *
 * Combines a border style with optional styling and per-side control.
 *
 * @immutable
 *
 * @api
 */
final readonly class Border
{
    /**
     * @param list<ControlSequenceIntroducer> $style
     *
     * @psalm-mutation-free
     */
    public function __construct(
        public BorderStyle $borderStyle = BorderStyle::Rounded,
        public array $style = [],
        public bool $top = true,
        public bool $right = true,
        public bool $bottom = true,
        public bool $left = true,
    ) {}

    /**
     * @pure
     */
    public static function rounded(ControlSequenceIntroducer ...$style): self
    {
        return new self(BorderStyle::Rounded, array_values($style));
    }

    /**
     * @pure
     */
    public static function plain(ControlSequenceIntroducer ...$style): self
    {
        return new self(BorderStyle::Plain, array_values($style));
    }

    /**
     * @pure
     */
    public static function double(ControlSequenceIntroducer ...$style): self
    {
        return new self(BorderStyle::Double, array_values($style));
    }

    /**
     * @pure
     */
    public static function thick(ControlSequenceIntroducer ...$style): self
    {
        return new self(BorderStyle::Thick, array_values($style));
    }

    /**
     * @return array{string, string, string, string, string, string}
     *  [top-left, top-right, bottom-left, bottom-right, horizontal, vertical]
     *
     * @psalm-mutation-free
     */
    public function characters(): array
    {
        return $this->borderStyle->characters();
    }
}
