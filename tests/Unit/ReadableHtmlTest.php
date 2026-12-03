<?php

namespace Tests\Unit;

use App\Support\ReadableHtml;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReadableHtmlTest extends TestCase
{
    #[Test]
    public function it_keeps_meaningful_formatting_and_adapts_word_layout_to_the_screen(): void
    {
        $html = '<p style="text-align: justify; margin-right: 17pt; margin-left: 29pt"><span style="font-size: 11pt; font-family: Times New Roman">Texte courant</span> '
            .'<strong>gras</strong> <em>italique</em> <span style="color: #C00000">rouge</span> '
            .'<span style="font-size: 18.5pt">grand</span></p>'
            .'<table style="width: 640px"><tr><td style="background-color: #C0C0C0"><span style="color: #EAEAEA">Pâle sur gris</span></td>'
            .'<td style="background-color: #1F3083"><span style="color: #FFFFFF">Blanc sur bleu</span></td></tr></table>';

        $out = (new ReadableHtml)->render($html)['html'];

        // Conservé : alignement, gras, italique, couleur lisible, texte clair sur fond foncé.
        $this->assertStringContainsString('text-align: justify', $out);
        $this->assertStringContainsString('<strong>gras</strong>', $out);
        $this->assertStringContainsString('<em>italique</em>', $out);
        $this->assertStringContainsString('color: #C00000', $out);
        $this->assertStringContainsString('color: #FFFFFF', $out);

        // Adapté : taille de corps, police, marges, largeur fixe, couleur illisible.
        $this->assertStringContainsString('<span>Texte courant</span>', $out);
        $this->assertStringContainsString('font-size: 1.6em', $out);         // 18,5 pt → relatif (plafonné)
        $this->assertStringContainsString('margin-left: 2em', $out);          // 29 pt → retrait relatif plafonné
        $this->assertStringNotContainsString('margin-right', $out);
        $this->assertStringNotContainsString('Times New Roman', $out);
        $this->assertStringNotContainsString('640px', $out);
        $this->assertStringNotContainsString('#EAEAEA', $out);
        $this->assertStringContainsString('<div class="table-scroll"><table>', $out);
    }

    #[Test]
    public function it_gives_each_subheading_a_unique_anchor_for_the_table_of_contents(): void
    {
        $result = (new ReadableHtml)->render('<h3>1. Définition</h3><p>a</p><h4>a. Production</h4><h3>1. Définition</h3>', 'c7');

        $this->assertSame([
            ['id' => 'c7-1-definition', 'level' => 3, 'text' => '1. Définition'],
            ['id' => 'c7-a-production', 'level' => 4, 'text' => 'a. Production'],
            ['id' => 'c7-1-definition-2', 'level' => 3, 'text' => '1. Définition'],
        ], $result['headings']);
        $this->assertStringContainsString('<h3 id="c7-1-definition">', $result['html']);
    }
}
