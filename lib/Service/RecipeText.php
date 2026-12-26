<?php
declare(strict_types=1);

namespace OCA\RecipeTools\Service;

/** Turns the fields of a Cookbook recipe.json into plain text pieces. */
class RecipeText {
    /** "PT1H30M" -> "1 hr 30 min" */
    public static function duration($iso): string {
        if (!is_string($iso) || $iso === '') {
            return '';
        }
        try {
            $i = new \DateInterval($iso);
        } catch (\Throwable) {
            return '';
        }
        $h = $i->d * 24 + $i->h;
        $parts = [];
        if ($h > 0) {
            $parts[] = $h . ' hr';
        }
        if ($i->i > 0) {
            $parts[] = $i->i . ' min';
        }
        return implode(' ', $parts);
    }

    /** Accepts plain strings, HowToStep objects and HowToSection objects. */
    public static function steps($instructions): array {
        $out = [];
        if (is_string($instructions)) {
            $instructions = preg_split('/\r?\n+/', $instructions);
        }
        foreach ((array)$instructions as $item) {
            if (is_string($item)) {
                $out[] = $item;
            } elseif (is_array($item) && isset($item['itemListElement'])) {
                $out = array_merge($out, self::steps($item['itemListElement']));
            } elseif (is_array($item) && isset($item['text'])) {
                $out[] = (string)$item['text'];
            }
        }
        return array_values(array_filter(array_map(fn ($s) => trim(strip_tags((string)$s)), $out), fn ($s) => $s !== ''));
    }

    public static function ingredients(array $recipe): array {
        return array_values(array_filter(
            array_map(fn ($i) => trim(strip_tags((string)$i)), (array)($recipe['recipeIngredient'] ?? [])),
            fn ($s) => $s !== ''
        ));
    }

    /** "Serves: 4 · Prep: 10 min · Cook: 1 hr" */
    public static function facts(array $recipe): string {
        $facts = [];
        if (!empty($recipe['recipeYield'])) {
            $y = $recipe['recipeYield'];
            $facts[] = 'Serves: ' . (is_array($y) ? implode(', ', $y) : $y);
        }
        foreach (['prepTime' => 'Prep', 'cookTime' => 'Cook', 'totalTime' => 'Total'] as $key => $label) {
            $t = self::duration($recipe[$key] ?? null);
            if ($t !== '') {
                $facts[] = $label . ': ' . $t;
            }
        }
        return implode('   ·   ', $facts);
    }

    public static function category(array $recipe): string {
        $c = $recipe['recipeCategory'] ?? '';
        if (is_array($c)) {
            $c = (string)($c[0] ?? '');
        }
        $c = trim((string)$c);
        return $c === '' ? 'Uncategorized' : $c;
    }
}
