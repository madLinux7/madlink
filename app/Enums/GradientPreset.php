<?php

declare(strict_types=1);

namespace App\Enums;

use App\Services\ColorService;

enum GradientPreset: string
{
    case BrandDefault = 'brand-default';
    case Yoda = 'yoda';
    case NeuroMancer = 'neuro-mancer';
    case BlackRose = 'black-rose';
    case ViceCity = 'vice-city';
    case PureLust = 'pure-lust';
    case AfterTheRain = 'after-the-rain';
    case Rastafari = 'rastafari';
    case HighFlame = 'high-flame';
    case SunsetLavender = 'sunset-lavender';
    case SummerIce = 'summer-ice';
    case VoidPurple = 'void-purple';
    case Aurora = 'aurora';
    case DeepSpace = 'deep-space';
    case NavyAbyss = 'navy-abyss';
    case DeepOcean = 'deep-ocean';
    case Midnight = 'midnight';
    case PureDark = 'pure-dark';
    case EggShell = 'egg-shell';

    public function css(): string
    {
        return match ($this) {
            self::BrandDefault => 'linear-gradient(135deg, #dd1818, rgb(188, 21, 203))',
            self::Yoda => 'linear-gradient(to top, #493240, #ff0099)',
            self::NeuroMancer => 'linear-gradient(to left, #b91d73, #f953c6)',
            self::BlackRose => 'linear-gradient(135deg, #fc67fa, #f4c4f3)',
            self::ViceCity => 'linear-gradient(to left, #ec6ead, #3494e6)',
            self::PureLust => 'linear-gradient(to bottom, #dd1818, #333333)',
            self::AfterTheRain => 'linear-gradient(to top, #cd93ff, #70e2ff, #9fff5b, #ffe83f, #ffa647, #ff75c3)',
            self::Rastafari => 'linear-gradient(to top, #ff0000, #fff200, #1e9600)',
            self::HighFlame => 'linear-gradient(110deg, #ff0000, #fdcf58)',
            self::SunsetLavender => 'linear-gradient(45deg, #DE8A4E 0%, #7182BF 100%)',
            self::SummerIce => 'linear-gradient(45deg, #c2e59c 0%, #64b3f4 100%)',
            self::VoidPurple => 'radial-gradient(circle at 30% 50%, #0d0d0d, #1a1a2e, #2d1b69)',
            self::Aurora => 'radial-gradient(circle at 50% 0%, #2d1b69, #0f0c29)',
            self::DeepSpace => 'linear-gradient(135deg, #0f0c29, #302b63, #24243e)',
            self::NavyAbyss => 'linear-gradient(135deg, #1a1a2e, #16213e, #0f3460)',
            self::DeepOcean => 'linear-gradient(180deg, #1e3a5f, #0b1929)',
            self::Midnight => 'linear-gradient(135deg, #232526, #414345)',
            self::PureDark => 'linear-gradient(135deg, #0c0c0c, #1c1c1c)',
            self::EggShell => 'linear-gradient(135deg, #ffffff, #eceef1)',
        };
    }

    public function displayName(): string
    {
        return match ($this) {
            self::BrandDefault => 'Brand Default',
            self::Yoda => 'Yoda',
            self::NeuroMancer => 'Neuro Mancer',
            self::BlackRose => 'Black Rosé',
            self::ViceCity => 'Vice City',
            self::PureLust => 'Pure Lust',
            self::AfterTheRain => 'After the Rain',
            self::Rastafari => 'Rastafari',
            self::HighFlame => 'High Flame',
            self::SunsetLavender => 'Sunset Lavender',
            self::SummerIce => 'Summer Ice',
            self::VoidPurple => 'Void Purple',
            self::Aurora => 'Aurora',
            self::DeepSpace => 'Deep Space',
            self::NavyAbyss => 'Navy Abyss',
            self::DeepOcean => 'Deep Ocean',
            self::Midnight => 'Midnight',
            self::PureDark => 'Pure Dark',
            self::EggShell => 'Eggshell',
        };
    }

    public function accentColor(): string
    {
        return match ($this) {
            self::BlackRose, self::AfterTheRain, self::Rastafari, self::SummerIce, self::EggShell => ColorService::DARK,
            default => ColorService::LIGHT,
        };
    }
}
