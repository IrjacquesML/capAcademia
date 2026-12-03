<?php

namespace Tests\Unit;

use App\Services\CourseImport\ChapterLabels;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ChapterLabelsTest extends TestCase
{
    #[Test]
    public function it_recognizes_numbered_chapter_labels(): void
    {
        $this->assertSame(['label' => 'theme', 'word' => 'Thème', 'number' => 3, 'rest' => 'L’entrepreneur'], ChapterLabels::match('Thème 3 : L’entrepreneur'));
        $this->assertSame(2, ChapterLabels::match('CHAPITRE II - Les réseaux')['number']);
        $this->assertSame('lecon', ChapterLabels::match('Leçon 4. Les fractions')['label']);
        $this->assertNull(ChapterLabels::match('Le thème 3 aborde l’entrepreneur'));
        $this->assertNull(ChapterLabels::match('1. Définition'));
    }

    #[Test]
    public function it_keeps_only_an_unbroken_sequence(): void
    {
        $this->assertSame([0, 2, 5], ChapterLabels::sequence([
            0 => 'Thème 1 : A',
            1 => 'Thème 3 : renvoi hors séquence',
            2 => 'Thème 2 : B',
            4 => 'Chapitre 1 : autre libellé, seul',
            5 => 'Thème 3 : C',
        ]));
        $this->assertSame([], ChapterLabels::sequence([0 => 'Thème 1 : seul']));
    }

    #[Test]
    public function it_detaches_a_subheading_glued_to_a_chapter_title_and_spots_noise(): void
    {
        $this->assertSame(
            ['Thème 7 : L’estimation du chiffre d’affaire et l’étude technique', '1. L’estimation du chiffre d’affaire (CA)'],
            ChapterLabels::splitTrailingSubheading('Thème 7 : L’estimation du chiffre d’affaire et l’étude technique 1. L’estimation du chiffre d’affaire (CA)'),
        );
        $this->assertSame(['Thème 2 : L’environnement', null], ChapterLabels::splitTrailingSubheading('Thème 2 : L’environnement'));

        $this->assertTrue(ChapterLabels::isNoise('ZZZIVMHVDJDGLULQIR'));     // filigrane codé
        $this->assertFalse(ChapterLabels::isNoise('INTRODUCTION'));
        $this->assertFalse(ChapterLabels::isNoise('Anticonstitutionnellement'));
        $this->assertFalse(ChapterLabels::isNoise('Le marketing mix'));
    }
}
