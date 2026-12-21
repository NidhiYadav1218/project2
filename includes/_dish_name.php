<?php
/**
 * includes/_dish_name.php
 * Splits a dish's name into (english, local/foreign, native-script) rows.
 * Some names are "Local Name (English Translation)" (Korean/Japanese/a few
 * Italian). Others have a separate english_name column (Mexican, most
 * Italian). Others are already fine in English as-is (Samosa, Pizza
 * Margherita, Tiramisu...) and just fall back to showing the same name.
 * Returns ['english'=>..,'local'=>.. or null,'native'=>.. or null].
 */
function split_dish_name(string $name, ?string $englishCol, ?string $native): array {
    $english = $englishCol ?: null;
    $local = $name;
    if (preg_match('/^(.*)\s\(([^()]+)\)\s*$/u', $name, $m)) {
        $local = trim($m[1]);
        if (!$english) $english = trim($m[2]);
    }
    if (!$english) $english = $name;
    return [
        'english' => $english,
        'local'   => ($local !== $english) ? $local : null,
        'native'  => (!empty($native) && $native !== $name) ? $native : null,
    ];
}
