@php
    $BORDER_BLACK = 'border: 2px solid var(--btn-shadow-color, #000);';
    $pbMarginX   = $linkButtonConfig['margin_x'] ?? 0;
    $pbGap       = $linkButtonConfig['gap'] ?? 14;
    $pbType      = $linkButtonConfig['form'] ?? 'rounded';
    $pbShadow    = $linkButtonConfig['shadow_type'] ?? 'drop_right';
    $pbBtnType   = $linkButtonConfig['type'] ?? 'filled';
    $pbRadius    = $pbType === 'rounded' ? '30px' : '0';

    // Shadow helpers
    $mix = function($pct, $base = '#000') {
        return "color-mix(in srgb, var(--btn-shadow-color, $base) $pct, transparent)";
    };
    $mixInset1 = function($pct) use ($mix) { return $mix($pct, 'rgb(50, 50, 93)'); };
    $mixInset2 = function($pct) use ($mix) { return $mix($pct, '#000'); };

    $resolvedBg = $linkButtonConfig['background_color'];
    $resolvedText = $linkButtonConfig['text_color'];
    $buttonShadowOverride = $linkButtonConfig['effective_shadow_color'];

    // Shadow definitions: [default, hover, active]
    $shadowMap = [
        'drop_right' => [
            'box-shadow: 4px 4px 0px var(--btn-shadow-color, rgba(0, 0, 0, 0.9)); ' . $BORDER_BLACK,
            'transform: translate(-2px, -2px); box-shadow: 6px 6px 0px var(--btn-shadow-color, rgba(0, 0, 0, 0.9));',
            'transform: translate(2px, 2px); box-shadow: 2px 2px 0px var(--btn-shadow-color, rgba(0, 0, 0, 0.9));',
        ],
        'drop_left' => [
            'box-shadow: -4px 4px 0px var(--btn-shadow-color, rgba(0, 0, 0, 0.9)); ' . $BORDER_BLACK,
            'transform: translate(2px, -2px); box-shadow: -6px 6px 0px var(--btn-shadow-color, rgba(0, 0, 0, 0.9));',
            'transform: translate(-2px, 2px); box-shadow: -2px 2px 0px var(--btn-shadow-color, rgba(0, 0, 0, 0.9));',
        ],
        'none' => [
            'box-shadow: none;',
            'transform: scale(1.02); filter: brightness(1.05);',
            'transform: scale(0.98);',
        ],
        'plain' => [
            'box-shadow: var(--btn-shadow-color, rgba(6, 24, 44, 0.4)) 0px 0px 0px 2px, var(--btn-shadow-color, rgba(6, 24, 44, 0.65)) 0px 4px 6px -1px, rgba(255, 255, 255, 0.08) 0px 1px 0px inset;',
            'transform: translateY(-1px); box-shadow: var(--btn-shadow-color, rgba(6, 24, 44, 0.5)) 0px 0px 0px 2px, var(--btn-shadow-color, rgba(6, 24, 44, 0.75)) 0px 6px 8px -1px, rgba(255, 255, 255, 0.12) 0px 1px 0px inset;',
            'transform: translateY(1px); box-shadow: var(--btn-shadow-color, rgba(6, 24, 44, 0.3)) 0px 0px 0px 2px, var(--btn-shadow-color, rgba(6, 24, 44, 0.55)) 0px 2px 4px -1px, rgba(255, 255, 255, 0.06) 0px 1px 0px inset;',
        ],
        'inset' => [
            'box-shadow: ' . $mixInset1('25%') . ' 0px 30px 60px -12px inset, ' . $mixInset2('30%') . ' 0px 18px 36px -18px inset;',
            'transform: translateY(-1px); box-shadow: ' . $mixInset1('15%') . ' 0px 20px 40px -8px inset, ' . $mixInset2('20%') . ' 0px 12px 24px -12px inset;',
            'transform: translateY(1px); box-shadow: ' . $mixInset1('35%') . ' 0px 40px 80px -16px inset, ' . $mixInset2('40%') . ' 0px 24px 48px -24px inset;',
        ],
        'lgbtq' => [
            'box-shadow: rgb(85, 91, 255) 0px 0px 0px 2px, rgb(31, 193, 27) 0px 0px 0px 4px, rgb(255, 217, 19) 0px 0px 0px 6px, rgb(255, 156, 85) 0px 0px 0px 8px, rgb(255, 85, 85) 0px 0px 0px 10px;',
            'transform: scale(1.03); box-shadow: rgb(85, 91, 255) 0px 0px 4px 2px, rgb(31, 193, 27) 0px 0px 4px 4px, rgb(255, 217, 19) 0px 0px 4px 6px, rgb(255, 156, 85) 0px 0px 4px 8px, rgb(255, 85, 85) 0px 0px 4px 10px;',
            'transform: scale(0.97); box-shadow: rgb(85, 91, 255) 0px 0px 0px 1px, rgb(31, 193, 27) 0px 0px 0px 2px, rgb(255, 217, 19) 0px 0px 0px 3px, rgb(255, 156, 85) 0px 0px 0px 4px, rgb(255, 85, 85) 0px 0px 0px 5px;',
        ],
        'glossy' => [
            'box-shadow: ' . $mix('17%') . ' 0px -23px 25px 0px inset, ' . $mix('15%') . ' 0px -36px 30px 0px inset, ' . $mix('10%') . ' 0px -79px 40px 0px inset, ' . $mix('6%') . ' 0px 2px 1px, ' . $mix('9%') . ' 0px 4px 2px, ' . $mix('9%') . ' 0px 8px 4px, ' . $mix('9%') . ' 0px 16px 8px, ' . $mix('9%') . ' 0px 32px 16px;',
            'transform: translateY(-2px); box-shadow: ' . $mix('20%') . ' 0px -23px 25px 0px inset, ' . $mix('18%') . ' 0px -36px 30px 0px inset, ' . $mix('12%') . ' 0px -79px 40px 0px inset, ' . $mix('8%') . ' 0px 4px 2px, ' . $mix('11%') . ' 0px 8px 4px, ' . $mix('11%') . ' 0px 12px 6px, ' . $mix('11%') . ' 0px 20px 12px, ' . $mix('11%') . ' 0px 40px 24px;',
            'transform: translateY(1px); box-shadow: ' . $mix('14%') . ' 0px -16px 18px 0px inset, ' . $mix('12%') . ' 0px -24px 20px 0px inset, ' . $mix('8%') . ' 0px -50px 28px 0px inset, ' . $mix('4%') . ' 0px 1px 1px, ' . $mix('6%') . ' 0px 2px 1px, ' . $mix('6%') . ' 0px 4px 2px, ' . $mix('6%') . ' 0px 8px 4px, ' . $mix('6%') . ' 0px 16px 8px;',
        ],
    ];

    $shadow = $shadowMap[$pbShadow] ?? $shadowMap['drop_right'];
@endphp
<style>
    /* Button list */
    [data-preview-links][data-preview-link-type="link_button"] {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: var(--preview-link-gap, {{ $pbGap }}px);
        padding-left: var(--preview-link-margin, {{ $pbMarginX }}px);
        padding-right: var(--preview-link-margin, {{ $pbMarginX }}px);
    }

    /* Button link */
    .link-button {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 100%;
        height: 64px;
        gap: 10px;
        padding: 16px 20px;

        @if($pbBtnType === 'outlined')
            backdrop-filter: blur(3px);
            background: rgba(255,255,255, 0.1);
            border: 3px solid {{ $resolvedBg }};
            color: {{ $resolvedBg }};
        @else
            background: {{ $resolvedBg }};
            color: {{ $resolvedText }};
        @endif

        @if($buttonShadowOverride)
            --btn-shadow-color: {{ $buttonShadowOverride }};
        @endif

        border-radius: var(--preview-link-radius, {{ $pbRadius }});
        text-decoration: none;
        font-family: var(--font-body);
        font-style: var(--font-body-style);
        font-synthesis: var(--font-body-synthesis);
        font-size: 16px;
        font-weight: var(--font-body-weight);
        {!! $shadow[0] !!}
        transition: transform 0.12s ease, box-shadow 0.12s ease, filter 0.12s ease, border-color 0.12s ease;
        position: relative;
        min-width: min(260px, 100%);
    }

    .link-button:hover {
        {!! $shadow[1] !!}
    }

    .link-button:active {
        {!! $shadow[2] !!}
    }

    .link-button-favicon {
        width: 20px;
        height: 20px;
        border-radius: 4px;
        object-fit: contain;
        flex-shrink: 0;
    }

    .link-button--favicon-right {
        flex-direction: row-reverse;
    }

    .link-button-title {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    /* Thumbnail inside button */
    .link-button {
        overflow: hidden;
    }

    .link-button-thumb {
        position: absolute;
        width: 64px;
        height: 64px;
        object-fit: cover;
        flex-shrink: 0;
        padding: .5rem;
    }

    .link-button--thumb-left .link-button-thumb {
        left: .5rem;
    }

    .link-button--thumb-right .link-button-thumb {
        right: .5rem;
    }

    /* Thumbnail Shapes */
    .link-button-thumb--rect {
        border-radius: 0;
    }

    .link-button-thumb--rounded {
        border-radius: 25%;
    }

    .link-button-thumb--round {
        border-radius: 50%;
    }
</style>
