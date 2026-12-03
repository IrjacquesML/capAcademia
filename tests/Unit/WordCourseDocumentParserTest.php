<?php

namespace Tests\Unit;

use App\Enums\QuestionType;
use App\Services\WordImport\WordCourseDocumentParser;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WordCourseDocumentParserTest extends TestCase
{
    #[Test]
    public function it_splits_a_word_document_into_course_chapters_and_quizzes(): void
    {
        $xml = $this->wordXml([
            ['Heading1', 'Algorithmique 1'],
            [null, 'Cours d’introduction à l’algorithmique.'],
            ['Heading2', 'Les algorithmes'],
            [null, 'Un algorithme est une suite d’instructions.'],
            ['Heading3', 'Interrogation du chapitre'],
            [null, '1. Un algorithme doit-il se terminer ?'],
            [null, 'a) Oui, sinon ce n’est pas un algorithme *'],
            [null, 'b) Non, une boucle infinie suffit'],
            [null, '2. Citez un langage vu en cours.'],
            [null, 'Réponse: Python'],
            ['Heading2', 'La complexité'],
            [null, 'On mesure le temps avec la notation grand O.'],
            [null, '1. Quelle notation désigne le pire des cas ?'],
            [null, 'a) Big O (juste)'],
            [null, 'b) Un simple tableau'],
        ]);

        $parsed = (new WordCourseDocumentParser)->parseXml($xml);

        $this->assertSame('Algorithmique 1', $parsed->title);
        $this->assertSame('Cours d’introduction à l’algorithmique.', $parsed->description);
        $this->assertCount(2, $parsed->chapters);

        $first = $parsed->chapters[0];
        $this->assertSame('Les algorithmes', $first->title);
        $this->assertStringContainsString('suite d’instructions', $first->content);
        $this->assertStringContainsString('<p style="text-align: justify">', $first->content);
        $this->assertCount(2, $first->questions);
        $this->assertSame(QuestionType::MultipleChoice, $first->questions[0]->type);
        $this->assertTrue($first->questions[0]->choices[0]['is_correct']);
        $this->assertFalse($first->questions[0]->choices[1]['is_correct']);
        $this->assertSame(QuestionType::Text, $first->questions[1]->type);
        $this->assertSame(['Python'], $first->questions[1]->accepted);

        $second = $parsed->chapters[1];
        $this->assertSame('La complexité', $second->title);
        $this->assertCount(1, $second->questions);
        $this->assertTrue($second->questions[0]->choices[0]['is_correct']);
    }

    #[Test]
    public function it_keeps_word_formatting_lists_and_tables_in_chapter_html(): void
    {
        $ns = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="'.$ns.'"><w:body>'
            .'<w:p><w:pPr><w:pStyle w:val="Heading1"/></w:pPr><w:r><w:t>Cours formaté</w:t></w:r></w:p>'
            .'<w:p><w:pPr><w:pStyle w:val="Heading2"/></w:pPr><w:r><w:t>Chapitre riche</w:t></w:r></w:p>'
            .'<w:p><w:r><w:t>Un </w:t></w:r><w:r><w:rPr><w:b/></w:rPr><w:t>algorithme</w:t></w:r><w:r><w:t> est </w:t></w:r><w:r><w:rPr><w:i/></w:rPr><w:t>précis</w:t></w:r><w:r><w:rPr><w:u w:val="single"/></w:rPr><w:t>.</w:t></w:r></w:p>'
            .'<w:p><w:r><w:t>Première ligne</w:t><w:br/><w:t>Deuxième ligne</w:t></w:r></w:p>'
            .'<w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:t>Centré</w:t></w:r></w:p>'
            .'<w:p><w:pPr><w:numPr><w:ilvl w:val="0"/><w:numId w:val="1"/></w:numPr></w:pPr><w:r><w:t>Premier point</w:t></w:r></w:p>'
            .'<w:p><w:pPr><w:numPr><w:ilvl w:val="0"/><w:numId w:val="1"/></w:numPr></w:pPr><w:r><w:t>Deuxième point</w:t></w:r></w:p>'
            .'<w:tbl><w:tr><w:tc><w:p><w:r><w:t>Cellule A</w:t></w:r></w:p></w:tc><w:tc><w:p><w:r><w:t>Cellule B</w:t></w:r></w:p></w:tc></w:tr></w:tbl>'
            .'</w:body></w:document>';

        $parsed = (new WordCourseDocumentParser)->parseXml($xml);
        $html = $parsed->chapters[0]->content;

        $this->assertStringContainsString('<strong>algorithme</strong>', $html);
        $this->assertStringContainsString('<em>précis</em>', $html);
        $this->assertStringContainsString('<u>.</u>', $html);
        $this->assertStringContainsString('Première ligne<br>Deuxième ligne', $html);
        $this->assertStringContainsString('text-align: justify', $html);
        $this->assertStringContainsString('<ul>', $html);
        $this->assertStringContainsString('<li>Premier point</li>', $html);
        $this->assertStringContainsString('<table>', $html);
        $this->assertStringContainsString('Cellule A', $html);
    }

    #[Test]
    public function it_recognizes_all_heading_levels_and_automatic_lettered_quiz_choices(): void
    {
        $ns = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
        $paragraph = fn (string $style, string $text): string => $this->wordXmlParagraph($style, $text);
        $listItem = fn (int $numId, string $text): string => '<w:p><w:pPr><w:numPr><w:ilvl w:val="0"/><w:numId w:val="'.$numId.'"/></w:numPr></w:pPr><w:r><w:t>'.$text.'</w:t></w:r></w:p>';
        $body = $paragraph('Heading1', 'Cours structuré')
            .$paragraph('Heading2', 'Chapitre')
            .$paragraph('Heading3', 'Section')
            .$paragraph('Heading4', 'Sous-section')
            .$paragraph('Heading5', 'Point détaillé')
            .$paragraph('Heading6', 'Dernier niveau')
            .'<w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:t>Texte centré</w:t></w:r></w:p>'
            .$listItem(10, 'Premier point alphabétique')
            .$paragraph('Heading3', 'Interrogation')
            .$listItem(11, 'Quelle est la bonne réponse ?')
            .$listItem(10, 'Première réponse')
            .$listItem(10, 'Deuxième réponse')
            .$listItem(10, 'Troisième réponse')
            .$listItem(10, 'Quatrième réponse')
            .$listItem(10, 'Cinquième réponse (juste)');
        $documentXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="'.$ns.'"><w:body>'.$body.'</w:body></w:document>';
        $numberingXml = '<w:numbering xmlns:w="'.$ns.'">'
            .'<w:abstractNum w:abstractNumId="0"><w:lvl w:ilvl="0"><w:numFmt w:val="lowerLetter"/></w:lvl></w:abstractNum>'
            .'<w:abstractNum w:abstractNumId="1"><w:lvl w:ilvl="0"><w:numFmt w:val="decimal"/></w:lvl></w:abstractNum>'
            .'<w:num w:numId="10"><w:abstractNumId w:val="0"/></w:num>'
            .'<w:num w:numId="11"><w:abstractNumId w:val="1"/></w:num>'
            .'</w:numbering>';

        $parsed = (new WordCourseDocumentParser)->parseXml($documentXml, numberingXml: $numberingXml);
        $chapter = $parsed->chapters[0];

        $this->assertStringContainsString('<h3 ', $chapter->content);
        $this->assertStringContainsString('<h4 ', $chapter->content);
        $this->assertStringContainsString('<h5 ', $chapter->content);
        $this->assertStringContainsString('<h6 ', $chapter->content);
        $this->assertStringContainsString('text-align: center', $chapter->content);
        $this->assertStringContainsString('<ol type="a">', $chapter->content);
        $this->assertCount(1, $chapter->questions);
        $this->assertCount(5, $chapter->questions[0]->choices);
        $this->assertSame('Cinquième réponse', $chapter->questions[0]->choices[4]['label']);
        $this->assertTrue($chapter->questions[0]->choices[4]['is_correct']);
    }

    #[Test]
    public function it_keeps_numbered_and_lettered_subheadings_inside_their_chapter(): void
    {
        $xml = $this->wordXml([
            ['Heading1', 'Cours structuré'],
            ['Heading2', 'Chapitre 1 — Introduction'],
            ['Heading2', 'a) Première idée'],
            ['Heading2', 'b) Deuxième idée'],
            ['Heading2', '1. Première étape'],
            ['Heading2', '2. Deuxième étape'],
            ['Heading2', '1.1 Détail de la première étape'],
            ['Heading2', '1.2 Autre détail de la première étape'],
            ['Heading2', 'Chapitre 2 — Conclusion'],
            [null, 'Fin du cours.'],
        ]);

        $parsed = (new WordCourseDocumentParser)->parseXml($xml);

        $this->assertCount(2, $parsed->chapters);
        $this->assertSame('Chapitre 1 — Introduction', $parsed->chapters[0]->title);
        $this->assertSame('Chapitre 2 — Conclusion', $parsed->chapters[1]->title);

        foreach ([
            'a) Première idée',
            'b) Deuxième idée',
            '1. Première étape',
            '2. Deuxième étape',
            '1.1 Détail de la première étape',
            '1.2 Autre détail de la première étape',
        ] as $subheading) {
            $this->assertStringContainsString($subheading, $parsed->chapters[0]->content);
        }
    }

    #[Test]
    public function it_uses_explicit_structure_words_and_clear_titles_without_splitting_numbered_lists(): void
    {
        $xml = $this->wordXml([
            ['Heading1', 'Cours structuré'],
            ['Heading2', 'Chapitre 1 — Notions'],
            [null, 'Le taux de croissance est de 1.5%.'],
            [null, '1. Premier élément de la liste'],
            [null, '2. Deuxième élément de la liste'],
            [null, '1.1 Détail du premier élément'],
            [null, '1. Introduction'],
            [null, 'Texte avec un saut'],
            [null, 'Module 2 — Applications'],
            [null, 'Contenu du module.'],
            [null, 'Leçon 3 : Exercices'],
            [null, 'Contenu de la leçon.'],
        ]);

        $parsed = (new WordCourseDocumentParser)->parseXml($xml);

        $this->assertCount(4, $parsed->chapters);
        $this->assertSame([
            'Chapitre 1 — Notions',
            '1. Introduction',
            'Module 2 — Applications',
            'Leçon 3 : Exercices',
        ], array_map(fn ($chapter) => $chapter->title, $parsed->chapters));
        $this->assertStringContainsString('1.5%.', $parsed->chapters[0]->content);
        $this->assertStringContainsString('1. Premier élément de la liste', $parsed->chapters[0]->content);
        $this->assertStringContainsString('2. Deuxième élément de la liste', $parsed->chapters[0]->content);
        $this->assertStringContainsString('1.1 Détail du premier élément', $parsed->chapters[0]->content);
    }

    #[Test]
    public function it_groups_chapters_under_parts_instead_of_taking_each_part_for_a_chapter(): void
    {
        $xml = $this->wordXml([
            ['Heading1', 'Première partie : les bases'],
            [null, 'Cette partie pose le vocabulaire.'],
            ['Heading2', 'I.1. Qu’est-ce qu’un réseau ?'],
            [null, 'Un réseau relie des machines.'],
            ['Heading3', 'I.1.1. Exemple'],
            [null, 'La salle informatique.'],
            ['Heading2', 'I.2. Le matériel'],
            [null, 'Câbles et commutateurs.'],
            ['Heading1', 'Deuxième partie : les protocoles'],
            ['Heading2', 'II.1. Le modèle OSI'],
            [null, 'Sept couches.'],
        ]);

        $parsed = (new WordCourseDocumentParser)->parseXml($xml, fallbackTitle: 'Réseaux');

        // Présentées comme dans l'import PDF : numéro de partie aligné sur celui des chapitres (I.1 → partie I).
        $this->assertSame(['I. Les bases', 'II. Les protocoles'], array_map(fn ($s) => $s->title, $parsed->sections));
        $this->assertStringContainsString('Cette partie pose le vocabulaire.', $parsed->sections[0]->introduction);
        $this->assertSame(['I.1. Qu’est-ce qu’un réseau ?', 'I.2. Le matériel', 'II.1. Le modèle OSI'], array_map(fn ($c) => $c->title, $parsed->chapters));
        $this->assertSame([0, 0, 1], array_map(fn ($c) => $c->section, $parsed->chapters));
        $this->assertStringContainsString('I.1.1. Exemple', $parsed->chapters[0]->content); // reste un intertitre du chapitre
    }

    #[Test]
    public function ordinary_heading_1_chapters_are_not_turned_into_parts(): void
    {
        $xml = $this->wordXml([
            ['Heading1', 'Les algorithmes'],
            [null, 'Texte.'],
            ['Heading2', 'Définition'],
            [null, 'Texte.'],
            ['Heading1', 'La complexité'],
            ['Heading2', 'Notation grand O'],
            [null, 'Texte.'],
        ]);

        $parsed = (new WordCourseDocumentParser)->parseXml($xml, fallbackTitle: 'Algo');

        $this->assertSame([], $parsed->sections);
        $this->assertSame(['Les algorithmes', 'La complexité'], array_map(fn ($c) => $c->title, $parsed->chapters));
    }

    #[Test]
    public function explicit_theme_labels_define_chapters_even_with_inconsistent_heading_styles(): void
    {
        // Structure du « Cours d’Entreprenariat » : styles Word appliqués au hasard.
        $xml = $this->wordXml([
            ['Title', 'Cours d’Entreprenariat'],
            ['Heading1', 'Thème 1 : L’entreprise'],
            [null, 'L’entreprise est une unité économique.'],
            ['Heading1', 'a. L’entreprise en tant qu’unité de production'],   // sous-point en Titre 1
            [null, 'Elle transforme des intrants.'],
            ['Heading2', '2.1. La notion de finalité'],
            [null, 'Texte sur la finalité.'],
            ['Heading1', 'Thème 2 : L’environnement'],
            ['Heading2', '1. Définition de l’environnement'],
            [null, 'Texte du thème 2.'],
            [null, 'Thème 3 : L’entrepreneur'],                               // thème sans style
            ['Heading2', 'a- Le brainstorming'],
            [null, 'Texte du thème 3.'],
            ['Heading2', 'Thème 4 : L’estimation et l’étude technique 1. L’estimation du CA'], // titre + sous-titre collés
            [null, 'Texte du thème 4.'],
            ['Heading1', 'ZZZIVMHVDJDGLULQIR'],                                 // filigrane codé
            ['Heading2', 'Annexe : Guide des formalités'],
            [null, 'Texte de l’annexe.'],
        ]);

        $parsed = (new WordCourseDocumentParser)->parseXml($xml, fallbackTitle: 'fichier');

        $this->assertSame('Cours d’Entreprenariat', $parsed->title);
        $this->assertNull($parsed->description);
        $this->assertSame([
            'Thème 1 : L’entreprise',
            'Thème 2 : L’environnement',
            'Thème 3 : L’entrepreneur',
            'Thème 4 : L’estimation et l’étude technique',
            'Annexe : Guide des formalités',
        ], array_map(fn ($c) => $c->title, $parsed->chapters));

        $first = $parsed->chapters[0]->content;
        $this->assertStringContainsString('L’entreprise est une unité économique.', $first); // plus dans la description
        $this->assertMatchesRegularExpression('#<h4[^>]*>a\. L’entreprise en tant qu’unité de production</h4>#u', $first);
        $this->assertMatchesRegularExpression('#<h4[^>]*>2\.1\. La notion de finalité</h4>#u', $first);
        $this->assertStringContainsString('<h3>1. L’estimation du CA</h3>', $parsed->chapters[3]->content);
        $this->assertStringNotContainsString('ZZZ', implode('', array_map(fn ($c) => $c->content, $parsed->chapters)));
        $this->assertStringContainsString('1 ligne(s) illisible(s) ignorée(s)', implode(' ', $parsed->notes));
    }

    #[Test]
    public function it_keeps_every_text_box_of_a_diagram_once_and_lists_inside_table_cells(): void
    {
        $box = fn (string $text): string => '<wps:wsp><wps:txbx><w:txbxContent><w:p><w:r><w:t>'.$text.'</w:t></w:r></w:p></w:txbxContent></wps:txbx></wps:wsp>';
        $vml = fn (string $text): string => '<v:shape><v:textbox><w:txbxContent><w:p><w:r><w:t>'.$text.'</w:t></w:r></w:p></w:txbxContent></v:textbox></v:shape>';
        $item = fn (string $text): string => '<w:p><w:pPr><w:numPr><w:ilvl w:val="0"/><w:numId w:val="7"/></w:numPr></w:pPr><w:r><w:t>'.$text.'</w:t></w:r></w:p>';

        $body = '<w:p><w:pPr><w:pStyle w:val="Heading2"/></w:pPr><w:r><w:t>Chapitre 1 : Le projet</w:t></w:r></w:p>'
            // Schéma : trois zones de texte groupées, enregistrées en version moderne ET en copie de secours VML.
            .'<w:p><w:r><mc:AlternateContent><mc:Choice Requires="wps"><w:drawing><wpg:wgp>'
            .$box('Projet personnel').$box('Personnalité').$box('Compétences')
            .'</wpg:wgp></w:drawing></mc:Choice><mc:Fallback><w:pict>'
            .$vml('Projet personnel').$vml('Personnalité').$vml('Compétences')
            .'</w:pict></mc:Fallback></mc:AlternateContent></w:r></w:p>'
            // Tableau dont une cellule contient une liste à puces.
            .'<w:tbl><w:tr><w:tc><w:p><w:r><w:t>Franchise</w:t></w:r></w:p></w:tc><w:tc>'
            .$item('Risque d’être copié.').$item('Gain du temps.')
            .'</w:tc></w:tr></w:tbl>'
            .'<w:p><w:pPr><w:pStyle w:val="Heading2"/></w:pPr><w:r><w:t>Chapitre 2 : Suite</w:t></w:r></w:p><w:p><w:r><w:t>Texte.</w:t></w:r></w:p>';

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"'
            .' xmlns:mc="http://schemas.openxmlformats.org/markup-compatibility/2006"'
            .' xmlns:wps="http://schemas.microsoft.com/office/word/2010/wordprocessingShape"'
            .' xmlns:wpg="http://schemas.microsoft.com/office/word/2010/wordprocessingGroup"'
            .' xmlns:v="urn:schemas-microsoft-com:vml"><w:body>'.$body.'</w:body></w:document>';

        $content = (new WordCourseDocumentParser)->parseXml($xml, fallbackTitle: 'Projet')->chapters[0]->content;

        // Les trois zones, chacune une seule fois (pas de doublon dû à la copie VML).
        foreach (['Projet personnel', 'Personnalité', 'Compétences'] as $label) {
            $this->assertSame(1, substr_count($content, $label), $label);
        }
        $this->assertStringContainsString('Projet personnel<br>Personnalité<br>Compétences', $content);

        // La liste de la cellule reste une liste.
        $this->assertStringContainsString('<ul><li>Risque d’être copié.</li><li>Gain du temps.</li></ul>', $content);
    }

    #[Test]
    public function the_documents_own_table_of_contents_is_removed_and_never_taken_for_chapters(): void
    {
        $xml = $this->wordXml([
            ['Title', 'Cours d’Entreprenariat'],
            ['TOCHeading', 'Table des matières'],
            ['TM1', 'Thème 1 : L’entreprise 3'],                 // table générée par Word (style « TM 1 »)
            ['TOC1', 'Thème 2 : L’environnement 7'],
            [null, 'Sommaire'],                                    // table tapée à la main
            [null, 'Thème 1 : L’entreprise ........ 3'],
            [null, 'Thème 2 : L’environnement ........ 7'],
            [null, 'Annexe ........ 12'],
            ['Heading1', 'Thème 1 : L’entreprise'],
            [null, 'Texte du thème 1.'],
            ['Heading1', 'Thème 2 : L’environnement'],
            [null, 'Texte du thème 2.'],
        ]);

        $parsed = (new WordCourseDocumentParser)->parseXml($xml, fallbackTitle: 'x');

        $this->assertSame(['Thème 1 : L’entreprise', 'Thème 2 : L’environnement'], array_map(fn ($c) => $c->title, $parsed->chapters));
        $this->assertStringContainsString('Texte du thème 1.', $parsed->chapters[0]->content);
        $all = implode('', array_map(fn ($c) => $c->content, $parsed->chapters)).$parsed->description;
        $this->assertStringNotContainsString('........', $all);
        $this->assertStringNotContainsString('Table des matières', $all);
        $this->assertStringContainsString('Table des matières du document retirée', implode(' ', $parsed->notes));
    }

    #[Test]
    public function a_word_automatic_table_of_contents_block_is_skipped(): void
    {
        $sdt = '<w:sdt><w:sdtPr><w:docPartObj><w:docPartGallery w:val="Table of Contents"/></w:docPartObj></w:sdtPr><w:sdtContent>'
            .'<w:p><w:r><w:t>Chapitre 1 : Les bases 2</w:t></w:r></w:p><w:p><w:r><w:t>Chapitre 2 : La suite 5</w:t></w:r></w:p>'
            .'</w:sdtContent></w:sdt>';
        $body = $sdt
            .'<w:p><w:pPr><w:pStyle w:val="Heading2"/></w:pPr><w:r><w:t>Chapitre 1 : Les bases</w:t></w:r></w:p><w:p><w:r><w:t>Texte 1.</w:t></w:r></w:p>'
            .'<w:p><w:pPr><w:pStyle w:val="Heading2"/></w:pPr><w:r><w:t>Chapitre 2 : La suite</w:t></w:r></w:p><w:p><w:r><w:t>Texte 2.</w:t></w:r></w:p>';
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$body.'</w:body></w:document>';

        $parsed = (new WordCourseDocumentParser)->parseXml($xml, fallbackTitle: 'x');

        $this->assertSame(['Chapitre 1 : Les bases', 'Chapitre 2 : La suite'], array_map(fn ($c) => $c->title, $parsed->chapters));
        $this->assertStringContainsString('Texte 1.', $parsed->chapters[0]->content);
    }

    #[Test]
    public function a_book_converted_from_pdf_is_split_by_its_numbering_with_its_table_of_contents_removed(): void
    {
        // Structure du « Réseaux de zéro » converti PDF → Word : styles incohérents, numéros collés,
        // sommaire avec entrées en « Titre 2 » et numéros de page collés, chapitre III.1 sans style.
        $xml = $this->wordXml([
            [null, 'VinceLes réseaux de zéromardi 02 juin 2026'],          // en-tête de page recopié
            ['Heading1', 'Table des matières'],
            [null, 'Introduction14'],
            ['Heading2', 'II.Un modèle qui en tient une couche41'],
            [null, 'I.1.Les réseaux : présentation générale19'],
            [null, 'II.1.Introduction aux protocoles43'],
            [null, 'Introduction. . . . . . . . . . . 43'],
            ['Heading1', 'Introduction'],
            [null, 'Salut les agrumes ! Bienvenue dans ce tutoriel.'],
            [null, 'Première partie Le concept et les bases'],
            ['Heading2', 'Introduction'],
            [null, 'Dans cette partie, beaucoup de théorie.'],
            ['Heading2', 'I.1.Les réseaux : présentation générale'],
            ['Heading3', 'I.1.1.C’est quoi un réseau ?'],
            [null, 'Un réseau est un groupe d’entités en communication.'],
            ['Heading2', 'I.2.Construire un réseau'],
            [null, 'Les câbles.'],
            [null, 'Deuxième partie'],
            ['Heading1', 'Un modèle qui en tient une couche'],
            [null, 'II.1.Introduction aux protocoles'],                     // chapitre SANS style de titre
            [null, 'Un protocole est une langue commune.'],
        ]);

        $parsed = (new WordCourseDocumentParser)->parseXml($xml, fallbackTitle: 'les-reseaux-de-zero');

        $this->assertSame('les-reseaux-de-zero', $parsed->title);   // pas l'en-tête de page daté
        $this->assertNull($parsed->description);                     // aucun reste de sommaire
        $this->assertSame(['I. Le concept et les bases', 'II. Un modèle qui en tient une couche'], array_map(fn ($s) => $s->title, $parsed->sections));
        $this->assertSame(
            ['Introduction', 'I.1. Les réseaux : présentation générale', 'I.2. Construire un réseau', 'II.1. Introduction aux protocoles'],
            array_map(fn ($c) => $c->title, $parsed->chapters),
        );
        $this->assertSame([null, 0, 0, 1], array_map(fn ($c) => $c->section, $parsed->chapters));
        $this->assertStringContainsString('Salut les agrumes', $parsed->chapters[0]->content);
        $this->assertStringContainsString('Dans cette partie, beaucoup de théorie.', $parsed->sections[0]->introduction);
        $this->assertMatchesRegularExpression('#<h3[^>]*>I\.1\.1\.C’est quoi un réseau \?</h3>#u', $parsed->chapters[1]->content);
        $this->assertStringContainsString('Un protocole est une langue commune.', $parsed->chapters[3]->content);
    }

    private function wordXmlParagraph(string $style, string $text): string
    {
        return '<w:p><w:pPr><w:pStyle w:val="'.$style.'"/></w:pPr><w:r><w:t>'
            .htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8')
            .'</w:t></w:r></w:p>';
    }

    /**
     * @param  list<array{0: ?string, 1: string}>  $paragraphs
     */
    private function wordXml(array $paragraphs): string
    {
        $body = '';

        foreach ($paragraphs as [$style, $text]) {
            $styleXml = $style
                ? '<w:pPr><w:pStyle w:val="'.$style.'"/></w:pPr>'
                : '';
            $body .= '<w:p>'.$styleXml.'<w:r><w:t>'.htmlspecialchars($text, ENT_XML1).'</w:t></w:r></w:p>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            .'<w:body>'.$body.'</w:body></w:document>';
    }
}
