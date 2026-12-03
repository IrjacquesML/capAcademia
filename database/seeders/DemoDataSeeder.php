<?php

namespace Database\Seeders;

use App\Enums\QuestionType;
use App\Enums\UserRole;
use App\Models\ChapterProgress;
use App\Models\Course;
use App\Models\Faculty;
use App\Models\Option;
use App\Models\Promotion;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\QuizGradingService;
use Database\Seeders\Concerns\BuildsChapters;
use Illuminate\Database\Seeder;

/**
 * Données de démonstration supplémentaires : sections (options), niveaux, cours avec
 * chapitres et interrogations, étudiants, et un parcours terminé pour tester le brevet de mérite.
 *
 * Idempotent et non destructif : relançable sans doublon, ne modifie jamais le mot de passe
 * d'un compte existant.
 *
 *   php artisan db:seed --class=DemoDataSeeder
 */
class DemoDataSeeder extends Seeder
{
    use BuildsChapters;

    public function run(): void
    {
        // Facultés (existantes ou nouvelle)
        $sciences = $this->faculty('faculte-des-sciences', 'Faculté des Sciences', 'FDS');
        $economie = $this->faculty('faculte-economie', 'Faculté d\'Économie et de Gestion', 'FEG');
        $droit = $this->faculty('faculte-de-droit', 'Faculté de Droit', 'FDD');
        $lettres = $this->faculty('faculte-des-lettres', 'Faculté des Lettres et Sciences Humaines', 'FLSH');

        // Sections (options)
        $informatique = $this->option($sciences, 'informatique', 'Informatique');
        $genieLogiciel = $this->option($sciences, 'genie-logiciel', 'Génie logiciel');
        $gestion = $this->option($economie, 'gestion-financiere', 'Gestion financière');
        $marketing = $this->option($economie, 'marketing', 'Marketing');
        $droitPublic = $this->option($droit, 'droit-public', 'Droit public');
        $sociologie = $this->option($lettres, 'sociologie', 'Sociologie');
        $communication = $this->option($lettres, 'communication', 'Sciences de l\'information et de la communication');

        // Niveaux (promotions)
        $l1 = $this->promotion('l1', 'Licence 1', 1);
        $l2 = $this->promotion('l2', 'Licence 2', 2);
        $this->promotion('l3', 'Licence 3', 3);
        $m1 = $this->promotion('m1', 'Master 1', 4);
        $this->promotion('m2', 'Master 2', 5);

        $this->seedReseaux($sciences, $informatique, $l1);
        $this->seedGenieLogiciel($sciences, $genieLogiciel, $l2);
        $this->seedMarketing($economie, $marketing, $l1);
        $this->seedAnalyseFinanciere($economie, $gestion, $m1);
        $this->seedDroitConstitutionnel($droit, $droitPublic, $l1);
        $this->seedSociologie($lettres, $sociologie, $l1);
        $this->seedCommunication($lettres, $communication, $l2);

        $this->seedUsers([
            // Étudiants
            ['kevin@univ.test', 'Kevin Mukendi', UserRole::Student, $sciences, $informatique, $l1],
            ['ruth@univ.test', 'Ruth Kasongo', UserRole::Student, $sciences, $informatique, $l1],
            ['emmanuel@univ.test', 'Emmanuel Ngoy', UserRole::Student, $sciences, $genieLogiciel, $l2],
            ['divine@univ.test', 'Divine Mpiana', UserRole::Student, $sciences, $genieLogiciel, $l2],
            ['samuel@univ.test', 'Samuel Kazadi', UserRole::Student, $sciences, $genieLogiciel, $l2],
            ['christelle@univ.test', 'Christelle Kanku', UserRole::Student, $economie, $marketing, $l1],
            ['benedicte@univ.test', 'Bénédicte Lumbu', UserRole::Student, $economie, $marketing, $l1],
            ['jonathan@univ.test', 'Jonathan Kabamba', UserRole::Student, $economie, $marketing, $l1],
            ['prisca@univ.test', 'Prisca Mujinga', UserRole::Student, $economie, $gestion, $m1],
            ['olivier@univ.test', 'Olivier Tshimanga', UserRole::Student, $economie, $gestion, $m1],
            ['merveille@univ.test', 'Merveille Kalonji', UserRole::Student, $droit, $droitPublic, $l1],
            ['israel@univ.test', 'Israël Mbaya', UserRole::Student, $droit, $droitPublic, $l1],
            ['rachel@univ.test', 'Rachel Odia', UserRole::Student, $droit, $droitPublic, $l1],
            ['gloire@univ.test', 'Gloire Banza', UserRole::Student, $lettres, $sociologie, $l1],
            ['naomie@univ.test', 'Naomie Kibonge', UserRole::Student, $lettres, $sociologie, $l1],
            ['tresor@univ.test', 'Trésor Mulumba', UserRole::Student, $lettres, $sociologie, $l1],
            ['dorcas@univ.test', 'Dorcas Mwanza', UserRole::Student, $lettres, $communication, $l2],
            ['jeremie@univ.test', 'Jérémie Kabasele', UserRole::Student, $lettres, $communication, $l2],
            // Enseignants
            ['beatrice@univ.test', 'Prof. Béatrice Kayembe', UserRole::Teacher, $lettres, $sociologie, null],
            ['albert@univ.test', 'Prof. Albert Lumumba', UserRole::Teacher, $droit, $droitPublic, null],
            ['lettres.admin@capacademia.test', 'Admin Faculté des Lettres', UserRole::Admin, $lettres, null, null],
        ]);

        // Parcours complet pour démontrer le brevet de mérite (Christelle, Marketing L1).
        $this->completeCourseFor('christelle@univ.test', 'principes-du-marketing', [1 => true, 2 => true, 3 => true]);
        // Parcours partiel avec une erreur (Jonathan) pour tester la reprise IA.
        $this->completeCourseFor('jonathan@univ.test', 'principes-du-marketing', [1 => false]);
    }

    private function seedReseaux(Faculty $faculty, Option $option, Promotion $promotion): void
    {
        $course = $this->course($faculty, $option, $promotion, 'reseaux-fondamentaux', 'Réseaux informatiques — fondamentaux',
            'Comprendre comment les ordinateurs communiquent : modèles en couches, adressage IP et protocoles de transport.');

        $this->chapter($course, 1, 'Le modèle OSI et le modèle TCP/IP', <<<'TXT'
Pour maîtriser la complexité des communications, on découpe le réseau en couches. Chaque couche rend un service à la couche supérieure et s'appuie sur la couche inférieure.

Le modèle OSI, normalisé par l'ISO, compte sept couches : physique, liaison de données, réseau, transport, session, présentation et application. Il sert surtout de référence pédagogique.

Le modèle TCP/IP, utilisé réellement sur Internet, en compte quatre : accès réseau, Internet, transport et application. La couche Internet correspond à la couche réseau d'OSI ; c'est là qu'opère le protocole IP.

Lorsqu'un message descend les couches, chaque couche ajoute son en-tête : c'est l'encapsulation. À la réception, les en-têtes sont retirés dans l'ordre inverse (désencapsulation).
TXT, [
            $this->mcq('Combien de couches compte le modèle OSI ?', 'Sept', ['Quatre', 'Cinq', 'Neuf']),
            $this->mcq('À quelle couche d\'OSI opère le protocole IP ?', 'La couche réseau', ['La couche transport', 'La couche physique', 'La couche application']),
            $this->text('Comment appelle-t-on l\'ajout successif d\'en-têtes par chaque couche (un mot) ?', ['encapsulation']),
        ]);

        $this->chapter($course, 2, 'L\'adressage IPv4', <<<'TXT'
Une adresse IPv4 est codée sur 32 bits, écrite en quatre octets décimaux séparés par des points, par exemple 192.168.1.10.

Elle se compose d'une partie réseau et d'une partie hôte. Le masque de sous-réseau indique où se situe la frontière : avec le masque 255.255.255.0 (noté /24), les 24 premiers bits identifient le réseau et les 8 derniers l'hôte, soit 254 hôtes utilisables.

Certaines plages sont privées et ne circulent pas sur Internet : 10.0.0.0/8, 172.16.0.0/12 et 192.168.0.0/16. Le NAT, configuré sur la box ou le routeur, permet à ces machines de partager une adresse publique.

L'épuisement des adresses IPv4 a conduit à IPv6, codé sur 128 bits.
TXT, [
            $this->mcq('Sur combien de bits une adresse IPv4 est-elle codée ?', '32 bits', ['16 bits', '64 bits', '128 bits']),
            $this->mcq('Laquelle de ces adresses est privée ?', '192.168.1.10', ['8.8.8.8', '41.243.10.5', '197.157.20.1']),
            $this->text('Quel mécanisme permet à des adresses privées de partager une adresse publique (sigle) ?', ['NAT']),
        ]);

        $this->chapter($course, 3, 'TCP et UDP', <<<'TXT'
La couche transport assure la communication de bout en bout entre applications, identifiées par des numéros de port (80 pour HTTP, 443 pour HTTPS, 53 pour DNS).

TCP est orienté connexion : il établit une connexion par une poignée de main en trois temps (SYN, SYN-ACK, ACK), numérote les segments, les accuse et retransmet ceux qui sont perdus. Il garantit un flux fiable et ordonné, au prix d'une latence supplémentaire.

UDP est sans connexion : il envoie des datagrammes sans garantie de livraison ni d'ordre. Plus léger et plus rapide, il convient à la voix sur IP, à la vidéo en direct ou aux requêtes DNS.
TXT, [
            $this->mcq('Quel protocole garantit une livraison fiable et ordonnée ?', 'TCP', ['UDP', 'IP', 'ARP']),
            $this->mcq('Quel port est associé par défaut à HTTPS ?', '443', ['80', '53', '21']),
            $this->text('Quel protocole de transport convient le mieux à la vidéo en direct (sigle) ?', ['UDP']),
        ]);
    }

    private function seedGenieLogiciel(Faculty $faculty, Option $option, Promotion $promotion): void
    {
        $course = $this->course($faculty, $option, $promotion, 'genie-logiciel-agile', 'Génie logiciel et méthodes agiles',
            'Du besoin au logiciel livré : cycles de vie, méthode Scrum et assurance qualité par les tests.');

        $this->chapter($course, 1, 'Cycles de vie du logiciel', <<<'TXT'
Le cycle de vie décrit les étapes de construction d'un logiciel : expression des besoins, analyse, conception, développement, tests, déploiement et maintenance.

Le modèle en cascade enchaîne ces phases de façon séquentielle ; chaque phase doit être validée avant la suivante. Il convient aux projets aux besoins stables, mais réagit mal aux changements tardifs.

Le cycle en V associe à chaque phase de conception une phase de test correspondante (les tests d'acceptation répondent aux besoins, les tests unitaires à la conception détaillée).

Les approches itératives et incrémentales livrent le produit par petites versions successives, ce qui permet d'intégrer les retours des utilisateurs tout au long du projet.
TXT, [
            $this->mcq('Quelle est la principale faiblesse du modèle en cascade ?', 'Il gère mal les changements de besoins tardifs', ['Il ne comporte aucune phase de test', 'Il impose des livraisons hebdomadaires', 'Il est réservé aux applications mobiles']),
            $this->mcq('Dans le cycle en V, à quoi répondent les tests d\'acceptation ?', 'À l\'expression des besoins', ['À la conception détaillée', 'Au code source uniquement', 'À la maintenance']),
            $this->text('Quelle phase vient après le déploiement dans le cycle de vie (un mot) ?', ['maintenance']),
        ]);

        $this->chapter($course, 2, 'La méthode Scrum', <<<'TXT'
Scrum est un cadre agile qui organise le travail en itérations de durée fixe, les sprints, généralement de deux à quatre semaines.

Trois rôles : le Product Owner porte la vision du produit et priorise le Product Backlog ; le Scrum Master facilite la démarche et lève les obstacles ; l'équipe de développement, auto-organisée, réalise l'incrément.

Les événements rythment le sprint : planification du sprint, mêlée quotidienne de quinze minutes (Daily Scrum), revue de sprint pour montrer l'incrément aux parties prenantes et rétrospective pour améliorer le fonctionnement de l'équipe.

Les artefacts sont le Product Backlog, le Sprint Backlog et l'incrément, qui doit respecter la définition de « terminé ».
TXT, [
            $this->mcq('Qui priorise le Product Backlog ?', 'Le Product Owner', ['Le Scrum Master', 'Le client final uniquement', 'Le testeur']),
            $this->mcq('Quelle est la durée habituelle de la mêlée quotidienne ?', '15 minutes', ['1 heure', '2 heures', 'Une demi-journée']),
            $this->text('Comment appelle-t-on une itération de durée fixe dans Scrum (un mot) ?', ['sprint']),
        ]);

        $this->chapter($course, 3, 'Tests et qualité logicielle', <<<'TXT'
Tester, c'est exécuter un logiciel dans le but d'y trouver des défauts. On distingue plusieurs niveaux : tests unitaires (une fonction ou une classe isolée), tests d'intégration (plusieurs composants ensemble), tests système et tests d'acceptation.

Les tests automatisés sont rejoués à chaque modification ; ils protègent contre les régressions. L'intégration continue exécute automatiquement la suite de tests à chaque envoi de code.

Le développement piloté par les tests (TDD) inverse l'ordre habituel : on écrit d'abord un test qui échoue, puis le code minimal pour le faire passer, puis on réusine (refactoring).

La couverture de code mesure la part du code exécutée par les tests ; elle est utile mais ne garantit pas l'absence de défauts.
TXT, [
            $this->mcq('Que vérifie un test unitaire ?', 'Une fonction ou une classe isolée', ['Le système complet en production', 'La satisfaction du client', 'Les performances du réseau']),
            $this->mcq('En TDD, que fait-on en premier ?', 'On écrit un test qui échoue', ['On écrit tout le code', 'On déploie en production', 'On mesure la couverture']),
            $this->text('Comment appelle-t-on la réapparition d\'un défaut déjà corrigé (un mot) ?', ['régression', 'regression']),
        ]);
    }

    private function seedMarketing(Faculty $faculty, Option $option, Promotion $promotion): void
    {
        $course = $this->course($faculty, $option, $promotion, 'principes-du-marketing', 'Principes du marketing',
            'Les bases du marketing : marché et segmentation, marketing-mix et comportement du consommateur, illustrés par des exemples d\'entreprises locales.');

        $this->chapter($course, 1, 'Le marché et la segmentation', <<<'TXT'
Le marché regroupe l'ensemble des clients, actuels et potentiels, d'un produit. L'entreprise ne peut pas satisfaire tout le monde de la même manière : elle segmente.

Segmenter, c'est découper le marché en groupes homogènes selon des critères géographiques (ville, région), sociodémographiques (âge, revenu), psychographiques (style de vie) ou comportementaux (fréquence d'achat).

Vient ensuite le ciblage : l'entreprise choisit le ou les segments qu'elle servira. Enfin, le positionnement définit la place que le produit doit occuper dans l'esprit des clients ciblés par rapport aux concurrents. Par exemple, une marque d'eau minérale peut se positionner sur la pureté et l'origine locale.
TXT, [
            $this->mcq('Qu\'est-ce que la segmentation ?', 'Découper le marché en groupes de clients homogènes', ['Fixer le prix de vente', 'Choisir un distributeur', 'Concevoir le logo de la marque']),
            $this->mcq('Le revenu est un critère de segmentation…', 'sociodémographique', ['géographique', 'comportemental', 'juridique']),
            $this->text('Quelle étape suit la segmentation et précède le positionnement (un mot) ?', ['ciblage']),
        ]);

        $this->chapter($course, 2, 'Le marketing-mix (les 4P)', <<<'TXT'
Le marketing-mix rassemble les leviers d'action de l'entreprise, résumés par les 4P : Product (produit), Price (prix), Place (distribution) et Promotion (communication).

Le produit couvre la qualité, la gamme, le conditionnement et les services associés. Le prix doit tenir compte des coûts, de la demande et de la concurrence. La distribution choisit les canaux (vente directe, grossistes, boutiques, commerce en ligne). La communication regroupe la publicité, les promotions, les relations publiques et les réseaux sociaux.

Ces leviers doivent être cohérents entre eux et avec le positionnement : un produit haut de gamme vendu à bas prix brouille l'image de la marque.
TXT, [
            $this->mcq('Que désigne le « Place » des 4P ?', 'La distribution', ['Le prix', 'La publicité', 'L\'emballage']),
            $this->mcq('Pourquoi les 4P doivent-ils être cohérents ?', 'Pour ne pas brouiller le positionnement de la marque', ['Pour réduire les impôts', 'Pour respecter le droit du travail', 'Pour simplifier la comptabilité']),
            $this->text('Combien de « P » compte le marketing-mix classique (chiffre) ?', ['4', 'quatre']),
        ]);

        $this->chapter($course, 3, 'Le comportement du consommateur', <<<'TXT'
Le processus d'achat se déroule en cinq étapes : la reconnaissance du besoin, la recherche d'information, l'évaluation des alternatives, la décision d'achat et le comportement après l'achat.

Plusieurs facteurs influencent ce processus : culturels (valeurs, religion), sociaux (famille, groupes de référence, leaders d'opinion), personnels (âge, profession, revenu) et psychologiques (motivation, perception, attitudes).

La pyramide de Maslow hiérarchise les besoins : physiologiques, sécurité, appartenance, estime et accomplissement. Après l'achat, la satisfaction favorise la fidélité ; l'insatisfaction se traduit souvent par un bouche-à-oreille négatif.
TXT, [
            $this->mcq('Quelle est la première étape du processus d\'achat ?', 'La reconnaissance du besoin', ['La décision d\'achat', 'L\'évaluation des alternatives', 'Le paiement']),
            $this->mcq('La famille est un facteur d\'influence…', 'social', ['psychologique', 'technique', 'géographique']),
            $this->text('Quel auteur a proposé une pyramide hiérarchisant les besoins (nom) ?', ['Maslow']),
        ]);
    }

    private function seedAnalyseFinanciere(Faculty $faculty, Option $option, Promotion $promotion): void
    {
        $course = $this->course($faculty, $option, $promotion, 'analyse-financiere-approfondie', 'Analyse financière approfondie',
            'Lire et interpréter les états financiers : équilibre financier, ratios de rentabilité et analyse de la capacité d\'autofinancement.');

        $this->chapter($course, 1, 'L\'équilibre financier : FR, BFR et trésorerie', <<<'TXT'
Le bilan fonctionnel classe les emplois et ressources selon leur cycle : investissement, financement et exploitation.

Le fonds de roulement (FR) est l'excédent des ressources stables sur les emplois stables. Le besoin en fonds de roulement (BFR) mesure le financement nécessaire au cycle d'exploitation : stocks plus créances clients moins dettes fournisseurs.

La trésorerie nette se déduit de la relation fondamentale : Trésorerie nette = FR − BFR. Une trésorerie négative signale que l'entreprise finance une partie de son exploitation par des concours bancaires courants, situation risquée si elle dure.
TXT, [
            $this->mcq('Comment calcule-t-on la trésorerie nette ?', 'FR − BFR', ['BFR − FR', 'FR + BFR', 'Capitaux propres − dettes']),
            $this->mcq('Lequel de ces éléments augmente le BFR ?', 'Une hausse des créances clients', ['Une hausse des dettes fournisseurs', 'Un apport en capital', 'Un emprunt à long terme']),
            $this->text('Quel sigle désigne le besoin en fonds de roulement ?', ['BFR']),
        ]);

        $this->chapter($course, 2, 'Les ratios de rentabilité', <<<'TXT'
La rentabilité économique (ROA) rapporte le résultat d'exploitation aux capitaux investis ; elle mesure la performance de l'outil de production, indépendamment de son financement.

La rentabilité financière (ROE) rapporte le résultat net aux capitaux propres ; elle intéresse les actionnaires.

L'effet de levier explique l'écart entre les deux : si la rentabilité économique est supérieure au coût de la dette, l'endettement augmente la rentabilité financière. À l'inverse, un endettement coûteux la dégrade : c'est l'effet de massue.
TXT, [
            $this->mcq('Que rapporte la rentabilité financière aux capitaux propres ?', 'Le résultat net', ['Le chiffre d\'affaires', 'Les dettes', 'Le BFR']),
            $this->mcq('Quand l\'endettement améliore-t-il la rentabilité financière ?', 'Quand la rentabilité économique dépasse le coût de la dette', ['Toujours', 'Jamais', 'Quand la trésorerie est négative']),
            $this->text('Comment nomme-t-on l\'effet par lequel la dette amplifie la rentabilité des capitaux propres (deux mots) ?', ['effet de levier', 'levier']),
        ]);

        $this->chapter($course, 3, 'La capacité d\'autofinancement', <<<'TXT'
La capacité d'autofinancement (CAF) représente le flux de ressources internes généré par l'activité. Par la méthode additive : CAF = résultat net + dotations aux amortissements et provisions − reprises − produits de cession d'actifs + valeur comptable des actifs cédés.

La CAF sert à rembourser les emprunts, financer les investissements et verser des dividendes. L'autofinancement est la part de la CAF conservée après distribution des dividendes.

Le ratio dettes financières / CAF mesure la capacité de remboursement : au-delà de trois à quatre années, les banquiers jugent généralement l'endettement élevé.
TXT, [
            $this->mcq('Que représente la CAF ?', 'Les ressources internes générées par l\'activité', ['Le montant des dettes', 'Le capital social', 'La valeur des stocks']),
            $this->mcq('Les dotations aux amortissements sont, dans la méthode additive…', 'ajoutées au résultat net', ['soustraites du résultat net', 'ignorées', 'ajoutées au BFR']),
            $this->text('Quel sigle désigne la capacité d\'autofinancement ?', ['CAF']),
        ]);
    }

    private function seedDroitConstitutionnel(Faculty $faculty, Option $option, Promotion $promotion): void
    {
        $course = $this->course($faculty, $option, $promotion, 'droit-constitutionnel', 'Droit constitutionnel',
            'Introduction au droit constitutionnel : la Constitution, la séparation des pouvoirs et le contrôle de constitutionnalité.');

        $this->chapter($course, 1, 'La Constitution', <<<'TXT'
La Constitution est la norme suprême de l'État. Elle organise les pouvoirs publics et garantit les droits et libertés fondamentaux.

Au sens formel, elle désigne le texte adopté selon une procédure spéciale et révisable selon une procédure plus exigeante que celle des lois ordinaires : on parle de constitution rigide. Une constitution souple peut être modifiée comme une loi ordinaire.

Le pouvoir constituant originaire crée une constitution nouvelle, souvent après une rupture politique. Le pouvoir constituant dérivé la révise dans les formes qu'elle prévoit.

Dans la hiérarchie des normes, décrite par Hans Kelsen, la Constitution se situe au sommet, au-dessus des traités, des lois et des règlements.
TXT, [
            $this->mcq('Qu\'est-ce qu\'une constitution rigide ?', 'Une constitution révisable selon une procédure plus exigeante que la loi ordinaire', ['Une constitution non écrite', 'Une constitution qui ne peut jamais être révisée', 'Une constitution imposée par l\'armée']),
            $this->mcq('Quel pouvoir révise la constitution dans les formes qu\'elle prévoit ?', 'Le pouvoir constituant dérivé', ['Le pouvoir constituant originaire', 'Le pouvoir judiciaire', 'Le pouvoir réglementaire']),
            $this->text('Quel juriste a théorisé la hiérarchie des normes (nom) ?', ['Kelsen', 'Hans Kelsen']),
        ]);

        $this->chapter($course, 2, 'La séparation des pouvoirs', <<<'TXT'
Formulée par Montesquieu dans « De l'esprit des lois », la séparation des pouvoirs vise à prévenir l'abus de pouvoir : « il faut que, par la disposition des choses, le pouvoir arrête le pouvoir ».

On distingue le pouvoir législatif (voter la loi), le pouvoir exécutif (l'appliquer et conduire la politique) et le pouvoir judiciaire (trancher les litiges).

Le régime parlementaire organise une collaboration des pouvoirs : le gouvernement est responsable devant le parlement, qui peut le renverser, et l'exécutif peut souvent dissoudre l'assemblée. Le régime présidentiel organise une séparation stricte : ni responsabilité politique du gouvernement, ni droit de dissolution.
TXT, [
            $this->mcq('Quel pouvoir est chargé de voter la loi ?', 'Le pouvoir législatif', ['Le pouvoir exécutif', 'Le pouvoir judiciaire', 'Le pouvoir constituant']),
            $this->mcq('Quel régime prévoit la responsabilité du gouvernement devant le parlement ?', 'Le régime parlementaire', ['Le régime présidentiel', 'La monarchie absolue', 'Aucun régime']),
            $this->text('Quel auteur a formulé la théorie de la séparation des pouvoirs (nom) ?', ['Montesquieu']),
        ]);

        $this->chapter($course, 3, 'Le contrôle de constitutionnalité', <<<'TXT'
Le contrôle de constitutionnalité vérifie la conformité des lois à la Constitution. Sans lui, la suprématie constitutionnelle resterait théorique.

Il peut être confié à une juridiction spécialisée, une Cour constitutionnelle (modèle européen ou kelsénien), ou à l'ensemble des juges ordinaires (modèle américain, issu de l'arrêt Marbury contre Madison de 1803).

Le contrôle peut être a priori, avant la promulgation de la loi, ou a posteriori, à l'occasion d'un procès, par voie d'exception. Une loi déclarée inconstitutionnelle ne peut être promulguée ou cesse de s'appliquer.
TXT, [
            $this->mcq('Que vérifie le contrôle de constitutionnalité ?', 'La conformité des lois à la Constitution', ['La légalité des contrats privés', 'La régularité des élections municipales uniquement', 'Les comptes publics']),
            $this->mcq('Quel arrêt fonde le contrôle par les juges ordinaires aux États-Unis ?', 'Marbury contre Madison', ['Brown contre Board of Education', 'Roe contre Wade', 'Miranda contre Arizona']),
            $this->text('Quand le contrôle a lieu avant la promulgation de la loi, on parle de contrôle a… (un mot) ?', ['priori', 'a priori']),
        ]);
    }

    private function seedSociologie(Faculty $faculty, Option $option, Promotion $promotion): void
    {
        $course = $this->course($faculty, $option, $promotion, 'introduction-sociologie', 'Introduction à la sociologie',
            'Les fondateurs de la sociologie, la socialisation et les méthodes d\'enquête en sciences sociales.');

        $this->chapter($course, 1, 'Les pères fondateurs', <<<'TXT'
La sociologie naît au XIXe siècle, dans une Europe bouleversée par l'industrialisation et l'urbanisation. Auguste Comte invente le mot « sociologie ».

Émile Durkheim veut étudier « les faits sociaux comme des choses » : des manières d'agir, de penser et de sentir extérieures à l'individu et qui s'imposent à lui. Son étude du suicide montre que ce phénomène, en apparence individuel, varie selon l'intégration sociale.

Max Weber propose une sociologie compréhensive : il s'agit de comprendre le sens que les individus donnent à leurs actions. Il distingue notamment l'action rationnelle en finalité, l'action rationnelle en valeur, l'action traditionnelle et l'action affective.
TXT, [
            $this->mcq('Qui a inventé le mot « sociologie » ?', 'Auguste Comte', ['Émile Durkheim', 'Max Weber', 'Karl Marx']),
            $this->mcq('Quelle approche est associée à Max Weber ?', 'La sociologie compréhensive', ['Le positivisme strict', 'La psychanalyse', 'Le behaviorisme']),
            $this->text('Quel sociologue recommande de traiter les faits sociaux comme des choses (nom) ?', ['Durkheim', 'Émile Durkheim', 'Emile Durkheim']),
        ]);

        $this->chapter($course, 2, 'La socialisation', <<<'TXT'
La socialisation est le processus par lequel un individu apprend et intériorise les normes et les valeurs de la société dans laquelle il vit.

La socialisation primaire se déroule pendant l'enfance, principalement au sein de la famille, puis de l'école. Elle est particulièrement durable.

La socialisation secondaire intervient tout au long de la vie adulte : milieu professionnel, associations, groupes religieux, médias. Elle peut renforcer ou transformer les dispositions acquises.

Pierre Bourdieu parle d'habitus pour désigner l'ensemble des dispositions durables, intériorisées par l'individu, qui orientent ses pratiques et ses goûts.
TXT, [
            $this->mcq('Où se déroule principalement la socialisation primaire ?', 'Dans la famille', ['Au travail', 'Dans un parti politique', 'Au parlement']),
            $this->mcq('La socialisation secondaire intervient…', 'tout au long de la vie adulte', ['uniquement avant 6 ans', 'jamais', 'seulement à l\'école primaire']),
            $this->text('Quel concept de Bourdieu désigne les dispositions durables intériorisées (un mot) ?', ['habitus']),
        ]);

        $this->chapter($course, 3, 'Les méthodes d\'enquête', <<<'TXT'
Le sociologue dispose de méthodes quantitatives et qualitatives.

Le questionnaire, administré à un échantillon représentatif, permet de mesurer des fréquences et des corrélations. La qualité de l'échantillon conditionne la validité des résultats.

L'entretien, souvent semi-directif, explore en profondeur les représentations et les trajectoires des personnes interrogées.

L'observation, participante ou non, consiste à étudier un groupe dans son environnement naturel. Le chercheur doit rester vigilant face à ses propres préjugés : c'est l'exigence de neutralité axiologique formulée par Weber.
TXT, [
            $this->mcq('Quelle méthode est principalement quantitative ?', 'Le questionnaire', ['L\'entretien semi-directif', 'L\'observation participante', 'Le récit de vie']),
            $this->mcq('Que doit être l\'échantillon d\'un questionnaire ?', 'Représentatif', ['Le plus petit possible', 'Composé d\'amis du chercheur', 'Choisi au hasard sans règle']),
            $this->text('Quelle exigence wébérienne invite le chercheur à tenir à distance ses jugements de valeur (deux mots) ?', ['neutralité axiologique']),
        ]);
    }

    private function seedCommunication(Faculty $faculty, Option $option, Promotion $promotion): void
    {
        $course = $this->course($faculty, $option, $promotion, 'communication-des-organisations', 'Communication des organisations',
            'Modèles de la communication, communication interne et externe, et gestion de crise.');

        $this->chapter($course, 1, 'Les modèles de la communication', <<<'TXT'
Le modèle de Shannon et Weaver (1949) décrit la communication comme la transmission d'un message d'un émetteur vers un récepteur, via un canal, en présence de bruit qui peut altérer le message.

Roman Jakobson enrichit cette approche en identifiant six fonctions du langage : expressive, conative, référentielle, phatique, métalinguistique et poétique.

L'école de Palo Alto rappelle qu'« on ne peut pas ne pas communiquer » : le silence et les attitudes sont eux aussi porteurs de sens. La communication y est vue comme un système d'interactions plutôt que comme un simple transfert d'information.
TXT, [
            $this->mcq('Dans le modèle de Shannon et Weaver, qu\'est-ce que le bruit ?', 'Ce qui peut altérer le message', ['Le message lui-même', 'Le récepteur', 'Le canal']),
            $this->mcq('Quelle école affirme qu\'« on ne peut pas ne pas communiquer » ?', 'L\'école de Palo Alto', ['L\'école de Francfort', 'L\'école de Chicago', 'L\'école des Annales']),
            $this->text('Combien de fonctions du langage Jakobson identifie-t-il (chiffre) ?', ['6', 'six']),
        ]);

        $this->chapter($course, 2, 'Communication interne et externe', <<<'TXT'
La communication interne s'adresse aux membres de l'organisation. Elle informe, coordonne et renforce le sentiment d'appartenance : notes de service, intranet, réunions, journal interne.

Elle peut être descendante (de la direction vers les équipes), ascendante (des équipes vers la direction) ou transversale (entre services).

La communication externe vise les clients, partenaires, médias et pouvoirs publics. On distingue la communication commerciale, centrée sur les produits, et la communication institutionnelle, centrée sur l'image et les valeurs de l'organisation.
TXT, [
            $this->mcq('Une remontée d\'information des équipes vers la direction est une communication…', 'ascendante', ['descendante', 'transversale', 'commerciale']),
            $this->mcq('Quelle communication est centrée sur l\'image et les valeurs de l\'organisation ?', 'La communication institutionnelle', ['La communication commerciale', 'La communication descendante', 'La communication technique']),
            $this->text('Citez un outil de communication interne mentionné dans le chapitre (un mot).', ['intranet', 'réunion', 'réunions', 'notes']),
        ]);

        $this->chapter($course, 3, 'La communication de crise', <<<'TXT'
Une crise est un événement qui menace la réputation ou le fonctionnement d'une organisation : accident, produit défectueux, scandale, cyberattaque.

La préparation est essentielle : cellule de crise identifiée, porte-parole désigné, messages types préparés à l'avance.

Pendant la crise, trois principes guident la communication : rapidité (occuper le terrain avant les rumeurs), transparence (reconnaître les faits établis) et empathie (montrer de la considération pour les victimes). Le silence est généralement interprété comme un aveu ou une indifférence.

Après la crise, un retour d'expérience permet de tirer les leçons et d'améliorer le dispositif.
TXT, [
            $this->mcq('Lequel de ces principes guide la communication de crise ?', 'La transparence', ['Le silence complet', 'Le déni systématique', 'L\'attente de la fin de la crise']),
            $this->mcq('Que faut-il désigner à l\'avance pour être prêt ?', 'Un porte-parole', ['Un nouveau logo', 'Un fournisseur', 'Un auditeur fiscal']),
            $this->text('Comment appelle-t-on l\'analyse menée après la crise pour en tirer des leçons (trois mots) ?', ['retour d\'expérience', 'retour d’expérience', 'RETEX']),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $questions
     */
    private function chapter(Course $course, int $position, string $title, string $content, array $questions): void
    {
        $this->chapterWithQuiz($course, $position, $title, $content, [
            'title' => 'Interrogation — '.$title,
            'passing_score' => 50,
            'questions' => $questions,
        ]);
    }

    /**
     * @param  list<string>  $wrong
     * @return array<string, mixed>
     */
    private function mcq(string $prompt, string $good, array $wrong): array
    {
        // La position de la bonne réponse varie d'une question à l'autre.
        $answers = array_map(fn (string $label): array => [$label, false], $wrong);
        array_splice($answers, crc32($prompt) % (count($wrong) + 1), 0, [[$good, true]]);

        return ['prompt' => $prompt, 'answers' => $answers];
    }

    /**
     * @param  list<string>  $accepted
     * @return array<string, mixed>
     */
    private function text(string $prompt, array $accepted): array
    {
        return ['type' => QuestionType::Text, 'prompt' => $prompt, 'accepted' => $accepted];
    }

    private function faculty(string $slug, string $name, string $code): Faculty
    {
        return Faculty::query()->firstOrCreate(['slug' => $slug], ['name' => $name, 'code' => $code]);
    }

    private function option(Faculty $faculty, string $slug, string $name): Option
    {
        return Option::query()->firstOrCreate(['faculty_id' => $faculty->id, 'slug' => $slug], ['name' => $name]);
    }

    private function promotion(string $slug, string $name, int $level): Promotion
    {
        return Promotion::query()->firstOrCreate(['slug' => $slug], ['name' => $name, 'level' => $level]);
    }

    private function course(Faculty $faculty, Option $option, Promotion $promotion, string $slug, string $title, string $description): Course
    {
        return Course::query()->updateOrCreate(
            [
                'faculty_id' => $faculty->id,
                'option_id' => $option->id,
                'promotion_id' => $promotion->id,
                'slug' => $slug,
            ],
            [
                'title' => $title,
                'description' => '<p>'.e($description).'</p>',
                'is_published' => true,
            ],
        );
    }

    /**
     * @param  list<array{0: string, 1: string, 2: UserRole, 3: ?Faculty, 4: ?Option, 5: ?Promotion}>  $users
     */
    private function seedUsers(array $users): void
    {
        foreach ($users as [$email, $name, $role, $faculty, $option, $promotion]) {
            // firstOrCreate : un compte existant (et son mot de passe) n'est jamais modifié.
            User::query()->firstOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'password' => 'password',
                    'role' => $role,
                    'faculty_id' => $faculty?->id,
                    'option_id' => $option?->id,
                    'promotion_id' => $promotion?->id,
                    'email_verified_at' => now(),
                ],
            );
        }
    }

    /**
     * Fait passer les interrogations des premiers chapitres à un étudiant.
     *
     * @param  array<int, bool>  $chapters  position => true si toutes les réponses sont justes
     */
    private function completeCourseFor(string $email, string $courseSlug, array $chapters): void
    {
        $user = User::query()->where('email', $email)->first();
        $course = Course::query()
            ->where('slug', $courseSlug)
            ->where('option_id', $user?->option_id)
            ->where('promotion_id', $user?->promotion_id)
            ->first();

        if ($user === null || $course === null) {
            return;
        }

        $grading = app(QuizGradingService::class);

        foreach ($chapters as $position => $allCorrect) {
            $chapter = $course->chapters()->where('position', $position)->with('quiz.questions.answers')->first();
            $quiz = $chapter?->quiz;

            if ($quiz === null || QuizAttempt::query()->where('user_id', $user->id)->where('quiz_id', $quiz->id)->exists()) {
                continue;
            }

            ChapterProgress::query()->firstOrCreate(
                ['user_id' => $user->id, 'chapter_id' => $chapter->id],
                ['read_at' => now()],
            );

            $answers = [];
            foreach ($quiz->questions as $index => $question) {
                // Sans « allCorrect », seule la première question est juste.
                $right = $allCorrect || $index === 0;
                $answers[$question->id] = $question->type === QuestionType::Text
                    ? ($right ? $question->answers->first()?->label : 'je ne sais pas')
                    : ($right
                        ? $question->answers->firstWhere('is_correct', true)?->id
                        : $question->answers->firstWhere('is_correct', false)?->id);
            }

            $grading->grade($quiz, $user, $answers);
        }
    }
}
