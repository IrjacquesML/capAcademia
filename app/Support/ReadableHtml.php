<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Str;

/**
 * Adapte le HTML d'un cours (déjà assaini) à la LECTURE sur écran, téléphone compris, sans toucher
 * au contenu enregistré ni à la mise en forme qui a du sens :
 *
 *   conservé : gras, italique, souligné, barré, exposant/indice, couleurs lisibles, surlignage,
 *              alignements, titres, listes, tableaux, images, liens ;
 *   adapté   : - taille de corps fixée par Word (« 10pt », « 11pt ») → taille de lecture du site ;
 *                les tailles plus grandes (titres, mises en valeur) deviennent relatives (em) ;
 *              - polices Word (Times New Roman, Calibri…) → police du site, homogène ;
 *              - marges et retraits en points → retraits relatifs plafonnés ; marges à droite retirées ;
 *              - largeurs / hauteurs fixes (paragraphes, tableaux, cellules) retirées : la page s'adapte à l'écran ;
 *              - couleur de texte illisible sur son fond (contraste < 3:1) retirée.
 *
 * Les intertitres (h3–h6) reçoivent un identifiant stable pour le sommaire (« Dans ce chapitre »).
 */
class ReadableHtml
{
    /** Taille de corps de référence de Word, en points. */
    private const BODY_PT = 11.0;

    /**
     * @return array{html: string, headings: list<array{id: string, level: int, text: string}>}
     */
    public function render(string $html, string $idPrefix = 's'): array
    {
        if (trim($html) === '') {
            return ['html' => '', 'headings' => []];
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="readable-root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($dom);
        $root = $xpath->query('//div[@id="readable-root"]')->item(0);
        if (! $root instanceof DOMElement) {
            return ['html' => $html, 'headings' => []];
        }

        foreach ($xpath->query('.//*[@style]', $root) as $element) {
            if ($element instanceof DOMElement) {
                $style = $this->adaptStyle($element->tagName, $element->getAttribute('style'), $this->inheritedBackground($element));
                $style === '' ? $element->removeAttribute('style') : $element->setAttribute('style', $style);
            }
        }

        // Tableaux : enveloppés pour défiler horizontalement sur petit écran sans élargir la page.
        foreach (iterator_to_array($xpath->query('.//table', $root)) as $table) {
            if ($table instanceof DOMElement && ! ($table->parentNode instanceof DOMElement && $table->parentNode->getAttribute('class') === 'table-scroll')) {
                $wrapper = $dom->createElement('div');
                $wrapper->setAttribute('class', 'table-scroll');
                $table->parentNode?->replaceChild($wrapper, $table);
                $wrapper->appendChild($table);
            }
        }

        $headings = [];
        $used = [];
        foreach ($xpath->query('.//h3|.//h4|.//h5|.//h6', $root) as $heading) {
            if (! $heading instanceof DOMElement) {
                continue;
            }
            $text = Str::squish($heading->textContent);
            if ($text === '') {
                continue;
            }
            $id = $idPrefix.'-'.(Str::slug(Str::limit($text, 60, '')) ?: 'section');
            $base = $id;
            for ($n = 2; isset($used[$id]); $n++) {
                $id = $base.'-'.$n;
            }
            $used[$id] = true;
            $heading->setAttribute('id', $id);
            $headings[] = ['id' => $id, 'level' => (int) substr($heading->tagName, 1), 'text' => $text];
        }

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }

        return ['html' => $out, 'headings' => $headings];
    }

    /**
     * Fond sur lequel s'affiche l'élément : le sien, sinon celui du parent le plus proche, sinon la page (blanc).
     *
     * @return array{0: int, 1: int, 2: int}
     */
    private function inheritedBackground(DOMElement $element): array
    {
        for ($node = $element->parentNode; $node instanceof DOMElement; $node = $node->parentNode) {
            if (preg_match('/background(?:-color)?\s*:\s*([^;]+)/i', $node->getAttribute('style'), $m) && ($rgb = $this->rgb($m[1])) !== null) {
                return $rgb;
            }
        }

        return [255, 255, 255];
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $inheritedBackground
     */
    private function adaptStyle(string $tag, string $style, array $inheritedBackground = [255, 255, 255]): string
    {
        $declarations = [];
        foreach (explode(';', $style) as $declaration) {
            if (! str_contains($declaration, ':')) {
                continue;
            }
            [$property, $value] = array_map('trim', explode(':', $declaration, 2));
            $declarations[strtolower($property)] = $value;
        }

        // Police : celle du site.
        unset($declarations['font-family']);

        // Taille : le corps de texte suit la taille de lecture ; le reste devient relatif.
        if (isset($declarations['font-size'])) {
            $pt = $this->toPoints($declarations['font-size']);
            if ($pt === null || $pt <= self::BODY_PT + 1.5) {
                unset($declarations['font-size']);
            } else {
                $declarations['font-size'] = rtrim(rtrim(number_format(min(1.6, $pt / self::BODY_PT), 2, '.', ''), '0'), '.').'em';
            }
        }

        // Marges : à droite inutiles ; retrait à gauche conservé mais relatif et plafonné.
        unset($declarations['margin-right'], $declarations['margin']);
        foreach (['margin-left', 'padding', 'text-indent'] as $property) {
            if (! isset($declarations[$property])) {
                continue;
            }
            $pt = $this->toPoints($declarations[$property]);
            if ($pt === null || $pt <= 2 || $property === 'padding') {
                unset($declarations[$property]);
            } else {
                $declarations[$property] = rtrim(rtrim(number_format(min(2.0, $pt / self::BODY_PT), 2, '.', ''), '0'), '.').'em';
            }
        }

        // Dimensions fixes : seule l'image garde sa largeur (plafonnée à l'écran par la feuille de style).
        if ($tag !== 'img') {
            unset($declarations['width'], $declarations['height'], $declarations['max-width']);
        }

        // Couleur illisible sur son fond (texte gris très clair sur blanc ou sur gris…).
        if (isset($declarations['color'])) {
            $text = $this->rgb($declarations['color']);
            $background = $this->rgb($declarations['background-color'] ?? $declarations['background'] ?? '') ?? $inheritedBackground;
            if ($text === null || $this->contrast($text, $background) < 3.0) {
                unset($declarations['color']);
            }
        }

        $parts = [];
        foreach ($declarations as $property => $value) {
            $parts[] = $property.': '.$value;
        }

        return implode('; ', $parts);
    }

    private function toPoints(string $value): ?float
    {
        if (! preg_match('/^(-?[\d.]+)\s*(pt|px|em|rem|%)?$/i', trim($value), $m)) {
            return null;
        }
        $number = (float) $m[1];

        return match (strtolower($m[2] ?? 'px')) {
            'pt' => $number,
            'px' => $number * 0.75,
            'em', 'rem' => $number * self::BODY_PT,
            '%' => $number / 100 * self::BODY_PT,
        };
    }

    /**
     * @return array{0: int, 1: int, 2: int}|null
     */
    private function rgb(string $color): ?array
    {
        $color = strtolower(trim($color));
        $named = ['white' => 'ffffff', 'black' => '000000', 'red' => 'ff0000', 'blue' => '0000ff', 'green' => '008000', 'yellow' => 'ffff00', 'gray' => '808080', 'grey' => '808080', 'silver' => 'c0c0c0'];
        $color = isset($named[$color]) ? '#'.$named[$color] : $color;

        if (preg_match('/^#([0-9a-f]{3})$/', $color, $m)) {
            $color = '#'.$m[1][0].$m[1][0].$m[1][1].$m[1][1].$m[1][2].$m[1][2];
        }
        if (preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/', $color, $m)) {
            return [hexdec($m[1]), hexdec($m[2]), hexdec($m[3])];
        }
        if (preg_match('/^rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/', $color, $m)) {
            return [(int) $m[1], (int) $m[2], (int) $m[3]];
        }

        return null;
    }

    /**
     * Rapport de contraste WCAG entre deux couleurs (1 à 21).
     *
     * @param  array{0: int, 1: int, 2: int}  $a
     * @param  array{0: int, 1: int, 2: int}  $b
     */
    private function contrast(array $a, array $b): float
    {
        $luminance = function (array $rgb): float {
            $channels = array_map(function (int $c): float {
                $c /= 255;

                return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
            }, $rgb);

            return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
        };

        [$light, $dark] = [max($luminance($a), $luminance($b)), min($luminance($a), $luminance($b))];

        return ($light + 0.05) / ($dark + 0.05);
    }
}
