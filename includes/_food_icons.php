<?php
/**
 * includes/_food_icons.php
 * A small library of inline "3D clay" style SVG icons — gradient-shaded,
 * layered shadows, soft specular highlight — used in place of flat emoji
 * everywhere a dish or category needs a visual. No external image files,
 * so nothing ever breaks with a missing asset.
 *
 * Usage: echo food_icon('pizza', 90);
 */

function food_icon_key_for_category(string $categoryName): string {
    $name = strtolower($categoryName);
    $map = [
        'pizza' => 'pizza',
        'chinese' => 'noodles',
        'south indian' => 'dosa',
        'starters' => 'starter',
        'main course' => 'thali',
        'dessert' => 'cake',
        'beverage' => 'drink',
        'jain' => 'leaf',
        'vegan' => 'sprout',
        'wraps' => 'wrap',
        'roll' => 'wrap',
        'sandwich' => 'sandwich',
        'soup' => 'soup',
        'salad' => 'salad',
        'ice cream' => 'icecream',
        'shake' => 'icecream',
        'italian' => 'pasta',
        'korean' => 'dumpling',
        'mexican' => 'taco',
        'japanese' => 'sushi',
        'thali' => 'thali',
        'combo' => 'combo',
        'alcohol' => 'alcohol',
        'indo-chinese' => 'noodles',
        'indo-american' => 'sandwich',
        'indo-french' => 'sandwich',
        'indian' => 'thali',
    ];
    foreach ($map as $needle => $key) {
        if (strpos($name, $needle) !== false) return $key;
    }
    return 'plate';
}

/**
 * Smarter icon lookup for the richer menu: many cuisine categories now
 * span very different dish types (a Japanese "Desserts" item shouldn't
 * get the sushi icon). Subcategory is checked first for these universal
 * dish-type signals; only falls back to the cuisine-level icon above
 * when the subcategory doesn't clearly indicate a different dish type.
 */
function food_icon_key_for_item(string $categoryName, ?string $subcategory = null): string {
    $sub = strtolower($subcategory ?? '');
    $subMap = [
        'soup' => 'soup',
        'salad' => 'salad',
        'dessert' => 'cake',
        'beverage' => 'drink',
        'starter' => 'starter',
        'pizza' => 'pizza',
        'pasta' => 'pasta',
        'tacos' => 'taco',
        'street food' => 'starter',
        'indo-chinese' => 'noodles',
        'indo-american' => 'sandwich',
        'indo-french' => 'sandwich',
        'thali' => 'thali',
        'rice' => 'noodles',
    ];
    foreach ($subMap as $needle => $key) {
        if (strpos($sub, $needle) !== false) return $key;
    }
    return food_icon_key_for_category($categoryName);
}

function food_icon(string $key, int $size = 90): string {
    $palettes = [
        'pizza'     => ['#ff8a3d', '#ff5e3a'],
        'noodles'   => ['#ffd166', '#f4a900'],
        'dosa'      => ['#f6c453', '#e8940c'],
        'starter'   => ['#ff9f6e', '#e8632e'],
        'thali'     => ['#ffb454', '#e8862a'],
        'cake'      => ['#ff8fab', '#e8558a'],
        'drink'     => ['#7fd8e8', '#2fa9c9'],
        'leaf'      => ['#8fe0a8', '#2fb872'],
        'sprout'    => ['#a8e88f', '#4fb84a'],
        'wrap'      => ['#f0c987', '#d99a3d'],
        'sandwich'  => ['#f2b880', '#d98a3d'],
        'soup'      => ['#ffb673', '#e8843a'],
        'salad'     => ['#9be09b', '#4aa84a'],
        'icecream'  => ['#ffb8d9', '#e878ac'],
        'plate'     => ['#c9a8ff', '#9b6dff'],
        'pasta'     => ['#ffe08a', '#e8a93a'],
        'taco'      => ['#ffcf7a', '#e8873a'],
        'sushi'     => ['#ffb3b3', '#e85a5a'],
        'dumpling'  => ['#bfe8ff', '#5fb3e8'],
        'combo'     => ['#d8c2ff', '#a870f0'],
        'alcohol'   => ['#e8c88a', '#b8862e'],
    ];
    [$light, $dark] = $palettes[$key] ?? $palettes['plate'];
    $gid = 'g_' . $key . '_' . substr(md5($key), 0, 6);
    $hid = 'h_' . $gid;

    // Base 3D clay tile: rounded squircle, gradient fill, top-left specular
    // highlight ellipse, bottom soft shadow ellipse for grounded depth.
    $base = "
    <defs>
        <linearGradient id=\"$gid\" x1=\"0%\" y1=\"0%\" x2=\"100%\" y2=\"100%\">
            <stop offset=\"0%\" stop-color=\"$light\"/>
            <stop offset=\"100%\" stop-color=\"$dark\"/>
        </linearGradient>
        <radialGradient id=\"$hid\" cx=\"35%\" cy=\"28%\" r=\"55%\">
            <stop offset=\"0%\" stop-color=\"#ffffff\" stop-opacity=\"0.55\"/>
            <stop offset=\"100%\" stop-color=\"#ffffff\" stop-opacity=\"0\"/>
        </radialGradient>
    </defs>
    <rect x=\"4\" y=\"4\" width=\"112\" height=\"112\" rx=\"30\" fill=\"url(#$gid)\"/>
    <rect x=\"4\" y=\"4\" width=\"112\" height=\"112\" rx=\"30\" fill=\"url(#$hid)\"/>
    <ellipse cx=\"60\" cy=\"104\" rx=\"38\" ry=\"7\" fill=\"#000000\" opacity=\"0.12\"/>
    ";

    $shapes = [
        'pizza' => '
            <path d="M60 34 L92 82 Q60 96 28 82 Z" fill="#fff4d6" stroke="#e8940c" stroke-width="2.5"/>
            <circle cx="52" cy="58" r="4.5" fill="#e2432a"/>
            <circle cx="68" cy="66" r="4" fill="#e2432a"/>
            <circle cx="58" cy="74" r="3.5" fill="#e2432a"/>
            <circle cx="70" cy="52" r="3" fill="#3aa35a"/>
        ',
        'noodles' => '
            <path d="M34 78 Q42 50 34 32" fill="none" stroke="#fff7e0" stroke-width="6" stroke-linecap="round"/>
            <path d="M50 80 Q58 48 50 30" fill="none" stroke="#fff7e0" stroke-width="6" stroke-linecap="round"/>
            <path d="M66 80 Q74 48 66 30" fill="none" stroke="#fff7e0" stroke-width="6" stroke-linecap="round"/>
            <path d="M82 78 Q88 50 80 32" fill="none" stroke="#fff7e0" stroke-width="6" stroke-linecap="round"/>
            <ellipse cx="60" cy="86" rx="34" ry="9" fill="#c97c14"/>
        ',
        'dosa' => '
            <ellipse cx="60" cy="66" rx="34" ry="14" fill="#f0d9a0" stroke="#c97c14" stroke-width="2"/>
            <path d="M30 62 Q60 42 90 62" fill="#fff2cc" stroke="#c97c14" stroke-width="2.5"/>
            <path d="M40 58 Q60 50 80 58 M44 64 Q60 58 76 64" fill="none" stroke="#e0b45c" stroke-width="2" stroke-linecap="round"/>
            <circle cx="60" cy="80" r="6" fill="#e8ab2e"/>
        ',
        'starter' => '
            <path d="M60 36 C74 44 82 60 78 78 C74 88 46 88 42 78 C38 60 46 44 60 36 Z" fill="#fff0dd" stroke="#c9601f" stroke-width="2.5"/>
            <path d="M60 36 C64 50 64 66 58 80" fill="none" stroke="#c9601f" stroke-width="2" opacity="0.6"/>
            <circle cx="50" cy="60" r="2" fill="#c9601f" opacity="0.5"/>
            <circle cx="68" cy="66" r="2" fill="#c9601f" opacity="0.5"/>
        ',
        'thali' => '
            <circle cx="60" cy="62" r="34" fill="#fff4de" stroke="#c9711f" stroke-width="2.5"/>
            <circle cx="46" cy="52" r="9" fill="#e2432a" opacity="0.85"/>
            <circle cx="72" cy="50" r="8" fill="#3aa35a" opacity="0.85"/>
            <circle cx="62" cy="72" r="10" fill="#e8ab2e" opacity="0.9"/>
            <circle cx="42" cy="72" r="7" fill="#a85f2e" opacity="0.85"/>
        ',
        'cake' => '
            <rect x="34" y="58" width="52" height="28" rx="4" fill="#fff0f5"/>
            <rect x="34" y="58" width="52" height="10" fill="#ff8fab"/>
            <path d="M40 58 L46 44 L52 58 Z" fill="#ff8fab"/>
            <path d="M56 58 L62 42 L68 58 Z" fill="#ff8fab"/>
            <path d="M72 58 L78 44 L84 58 Z" fill="#ff8fab"/>
            <rect x="58" y="30" width="4" height="10" fill="#e8558a"/>
            <ellipse cx="60" cy="28" rx="3" ry="4" fill="#ffcf5c"/>
        ',
        'drink' => '
            <path d="M42 40 L78 40 L72 88 L48 88 Z" fill="#eafcff" stroke="#2fa9c9" stroke-width="2.5"/>
            <path d="M46 52 L74 52" stroke="#7fd8e8" stroke-width="4"/>
            <rect x="57" y="24" width="6" height="20" rx="3" fill="#2fa9c9"/>
        ',
        'leaf' => '
            <path d="M60 32 C84 32 90 56 76 76 C60 96 36 88 34 66 C32 46 42 32 60 32 Z" fill="#eafff0" stroke="#2fb872" stroke-width="2.5"/>
            <path d="M60 40 C58 56 58 70 46 82" fill="none" stroke="#2fb872" stroke-width="2.5" stroke-linecap="round"/>
        ',
        'sprout' => '
            <path d="M60 88 L60 54" stroke="#4fb84a" stroke-width="5" stroke-linecap="round"/>
            <path d="M60 60 C40 60 34 42 40 30 C56 34 62 48 60 60 Z" fill="#c8f5c0"/>
            <path d="M60 66 C80 66 86 48 80 36 C64 40 58 54 60 66 Z" fill="#a8e88f"/>
        ',
        'wrap' => '
            <path d="M40 34 L80 34 Q92 34 92 62 Q92 90 60 90 Q28 90 28 62 Q28 34 40 34 Z" fill="#fff3da" stroke="#d99a3d" stroke-width="2.5"/>
            <path d="M34 48 Q60 58 86 48 M32 62 Q60 74 88 62 M38 76 Q60 84 82 76" fill="none" stroke="#d99a3d" stroke-width="2" opacity="0.55"/>
        ',
        'sandwich' => '
            <path d="M30 78 L90 78 L60 40 Z" fill="#fff3da" stroke="#d98a3d" stroke-width="2.5"/>
            <rect x="30" y="78" width="60" height="8" rx="3" fill="#e8bd6a"/>
            <path d="M42 78 L48 62 M58 78 L64 58 M74 78 L80 64" stroke="#3aa35a" stroke-width="3" stroke-linecap="round"/>
        ',
        'soup' => '
            <path d="M32 58 Q32 88 60 90 Q88 88 88 58 Z" fill="#fff2e0" stroke="#e8843a" stroke-width="2.5"/>
            <path d="M46 44 C42 38 48 34 44 26 M60 44 C56 38 62 34 58 26 M74 44 C70 38 76 34 72 26" fill="none" stroke="#f2a35c" stroke-width="3" stroke-linecap="round"/>
        ',
        'salad' => '
            <path d="M30 62 Q30 88 60 90 Q90 88 90 62 Z" fill="#f2fff0" stroke="#4aa84a" stroke-width="2.5"/>
            <circle cx="46" cy="56" r="6" fill="#e2432a"/>
            <circle cx="60" cy="50" r="7" fill="#8fe08f"/>
            <circle cx="74" cy="56" r="5.5" fill="#ffcf5c"/>
        ',
        'icecream' => '
            <path d="M46 58 L74 58 L60 90 Z" fill="#f6cf9e" stroke="#d99a3d" stroke-width="2"/>
            <circle cx="60" cy="46" r="16" fill="#fff0f5"/>
            <circle cx="49" cy="40" r="10" fill="#ffd6e5"/>
            <circle cx="71" cy="40" r="10" fill="#ffe8c2"/>
        ',
        'plate' => '
            <circle cx="60" cy="62" r="30" fill="#f3ecff" stroke="#9b6dff" stroke-width="2.5"/>
            <circle cx="60" cy="62" r="16" fill="#e3d4ff"/>
        ',
        'pasta' => '
            <path d="M32 82 Q32 90 60 90 Q88 90 88 82 Z" fill="#e8a93a"/>
            <path d="M38 50 Q34 66 44 80 M50 46 Q46 64 56 80 M62 46 Q58 64 68 80 M74 50 Q70 66 80 80" fill="none" stroke="#fff2cc" stroke-width="6" stroke-linecap="round"/>
            <circle cx="52" cy="58" r="4" fill="#e2432a"/>
            <circle cx="66" cy="62" r="3.5" fill="#3aa35a"/>
        ',
        'taco' => '
            <path d="M28 66 Q60 30 92 66 Q60 60 28 66 Z" fill="#f6d488" stroke="#c98a1f" stroke-width="2.5"/>
            <path d="M32 64 Q60 78 88 64 L86 70 Q60 84 34 70 Z" fill="#e2432a" opacity="0.85"/>
            <circle cx="50" cy="58" r="2.5" fill="#3aa35a"/>
            <circle cx="66" cy="58" r="2.5" fill="#fff0dd"/>
        ',
        'sushi' => '
            <rect x="34" y="46" width="52" height="30" rx="8" fill="#fff7ee" stroke="#e2432a" stroke-width="2.5"/>
            <rect x="34" y="46" width="52" height="10" rx="5" fill="#3a3540"/>
            <circle cx="60" cy="61" r="7" fill="#ff8a8a"/>
        ',
        'dumpling' => '
            <path d="M60 38 C40 38 30 54 34 70 C38 86 82 86 86 70 C90 54 80 38 60 38 Z" fill="#fff7ee" stroke="#5fb3e8" stroke-width="2.5"/>
            <path d="M42 46 Q60 34 78 46" fill="none" stroke="#5fb3e8" stroke-width="2.5"/>
            <circle cx="60" cy="42" r="2.5" fill="#5fb3e8"/>
        ',
        'combo' => '
            <rect x="30" y="52" width="60" height="34" rx="8" fill="#fff4ff" stroke="#a870f0" stroke-width="2.5"/>
            <line x1="60" y1="52" x2="60" y2="86" stroke="#a870f0" stroke-width="2"/>
            <circle cx="45" cy="68" r="8" fill="#ffcf7a"/>
            <rect x="68" y="60" width="16" height="18" rx="3" fill="#8fe0a8"/>
        ',
        'alcohol' => '
            <path d="M40 34 L80 34 L68 62 L68 84 L80 84 M68 84 L52 84 L64 62 L52 34" fill="none" stroke="#b8862e" stroke-width="2.5" stroke-linejoin="round"/>
            <path d="M44 40 L76 40" stroke="#e8c88a" stroke-width="4"/>
        ',
    ];

    $shape = $shapes[$key] ?? $shapes['plate'];

    return "<svg width=\"$size\" height=\"$size\" viewBox=\"0 0 120 120\" xmlns=\"http://www.w3.org/2000/svg\">$base$shape</svg>";
}
