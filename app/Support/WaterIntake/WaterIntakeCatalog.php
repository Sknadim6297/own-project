<?php

namespace App\Support\WaterIntake;

class WaterIntakeCatalog
{
    public const TIMEZONE = 'Asia/Kolkata';

    /** Default personal preference only — not a medical prescription. */
    public const DEFAULT_GOAL_ML = 2000;

    public const GOAL_MIN_ML = 250;

    public const GOAL_MAX_ML = 10000;

    public const ENTRY_MIN_ML = 1;

    public const ENTRY_MAX_ML = 5000;

    /**
     * UI presets only — not medical recommendations.
     *
     * @var list<array{ml: int, icon: string, label: string}>
     */
    public const QUICK_ADDS = [
        ['ml' => 100, 'icon' => 'droplet', 'label' => 'Sip'],
        ['ml' => 150, 'icon' => 'cup-soda', 'label' => 'Small glass'],
        ['ml' => 200, 'icon' => 'cup-soda', 'label' => 'Cup'],
        ['ml' => 250, 'icon' => 'droplet', 'label' => 'Regular glass'],
        ['ml' => 500, 'icon' => 'droplets', 'label' => 'Bottle'],
    ];

    /** @deprecated Prefer QUICK_ADDS; kept for callers that expect bare ml list. */
    public const QUICK_ADD_ML = [100, 150, 200, 250, 500];

    /**
     * Goal input shortcuts only — not medical recommendations.
     *
     * @var list<int>
     */
    public const GOAL_PRESETS_ML = [1000, 1500, 2000, 2500, 3000];

    public const DISPLAY_UNITS = ['ml', 'L'];
}
