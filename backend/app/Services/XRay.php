<?php

namespace App\Services;

/** Collects "what just happened" notes for the demo panel. Never pass secrets. */
class XRay
{
    private array $steps = [];

    public function add(string $title, string $detail): void
    {
        $this->steps[] = ['title' => $title, 'detail' => $detail];
    }

    public static function short(string $value, int $length = 48): string
    {
        return strlen($value) > $length ? substr($value, 0, $length).'…' : $value;
    }

    public function steps(): array
    {
        return $this->steps;
    }
}
