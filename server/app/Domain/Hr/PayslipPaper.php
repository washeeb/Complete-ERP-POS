<?php

namespace App\Domain\Hr;

/**
 * How payslips are put on paper (owner 2026-12-20): one person per A4 page, one per A5 page, or two people on an A4 page
 * to cut apart; upright or sideways. "Automatic" picks the way that suits the longest payslip.
 */
final class PayslipPaper
{
    public const PAPERS = ['a4' => 'A4, one person a page', 'a5' => 'A5, one person a page', 'two' => 'A4, two people a page'];

    public const TURNS = ['auto' => 'Automatic', 'portrait' => 'Portrait (upright)', 'landscape' => 'Landscape (sideways)'];

    /** Earnings or deductions that still fit under each other on half an A4 page lying down. */
    private const SHORT = 7;

    private function __construct(public readonly string $paper, public readonly string $turn, public readonly string $asked) {}

    /** @param  int  $lines  the most earnings or deductions on one of the payslips */
    public static function of(array $p, int $lines): self
    {
        $paper = is_string($p['paper'] ?? null) && isset(self::PAPERS[$p['paper']]) ? $p['paper'] : 'a4';
        $asked = is_string($p['turn'] ?? null) && isset(self::TURNS[$p['turn']]) ? $p['turn'] : 'auto';
        $short = $lines <= self::SHORT;
        $turn = $asked !== 'auto' ? $asked : match ($paper) {
            'a5' => $short ? 'landscape' : 'portrait',
            'two' => $short ? 'portrait' : 'landscape', // two wide halves above each other, or two tall ones side by side
            default => 'portrait',
        };

        return new self($paper, $turn, $asked);
    }

    public function perPage(): int
    {
        return $this->paper === 'two' ? 2 : 1;
    }

    /** @return array{0: int, 1: int} the page in millimetres: width, height */
    public function page(): array
    {
        $size = $this->paper === 'a5' ? [148, 210] : [210, 297];

        return $this->turn === 'landscape' ? array_reverse($size) : $size;
    }

    /** @return array{0: int|float, 1: int|float} one payslip's own space in millimetres: width, height */
    public function slip(): array
    {
        [$w, $h] = $this->page();

        return $this->paper !== 'two' ? [$w, $h] : ($this->turn === 'portrait' ? [$w, $h / 2] : [$w / 2, $h]);
    }
}
