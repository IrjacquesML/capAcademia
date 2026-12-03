import 'package:capacademia_mobile/models/models.dart';
import 'package:capacademia_mobile/widgets/course_html.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('le contenu du chapitre est mis en forme, avec son sommaire', (
    tester,
  ) async {
    const html =
        '<h3 id="c1-definition">1. Définition</h3>'
        '<p style="text-align: justify">L’entreprise est une <strong>unité économique</strong>.</p>'
        '<ul><li>Travail</li><li>Capital</li></ul>'
        '<h3 id="c1-finalites">2. Les finalités</h3>'
        '<div class="table-scroll"><table><tr><th>Notion</th><th>Définition</th></tr>'
        '<tr><td>Intrants</td><td>Flux d’entrée</td></tr></table></div>';

    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: SingleChildScrollView(
            child: CourseHtml(
              html: html,
              sections: [
                ChapterSection(
                  id: 'c1-definition',
                  level: 3,
                  text: '1. Définition',
                ),
                ChapterSection(
                  id: 'c1-finalites',
                  level: 3,
                  text: '2. Les finalités',
                ),
              ],
            ),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    // Aucune balise affichée en clair : le HTML est rendu.
    expect(find.textContaining('<strong>', findRichText: true), findsNothing);
    expect(
      find.textContaining('Dans ce chapitre', findRichText: true),
      findsOneWidget,
    );
    // Titre présent dans le sommaire ET dans le contenu.
    expect(
      find.textContaining('1. Définition', findRichText: true),
      findsNWidgets(2),
    );
    expect(
      find.textContaining('unité économique', findRichText: true),
      findsOneWidget,
    );
    expect(find.textContaining('Capital', findRichText: true), findsOneWidget);
    expect(
      find.textContaining('Flux d’entrée', findRichText: true),
      findsOneWidget,
    );
    expect(tester.takeException(), isNull);
  });

  testWidgets(
    'sur un téléphone étroit, un tableau très large et un long titre ne débordent pas',
    (tester) async {
      tester.view.physicalSize = const Size(360, 800);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);

      final header = List.generate(8, (i) => '<th>Année ${i + 1}</th>').join();
      final row = List.generate(
        8,
        (i) => '<td>${(i + 1) * 1250} dhs</td>',
      ).join();
      final html =
          '<h3 id="c8-plan">4. Le plan de trésorerie et le détail des encaissements et décaissements mensuels</h3>'
          '<div class="table-scroll"><table><tr><th>Investissement</th>$header</tr>'
          '<tr><td>Fonds de commerce</td>$row</tr></table></div>'
          '<p>Unmotextrêmementlongsansespacequidevraitpouvoirsecouperproprementsurunpetitécran.</p>';

      await tester.pumpWidget(
        MaterialApp(
          home: Scaffold(
            body: SingleChildScrollView(child: CourseHtml(html: html)),
          ),
        ),
      );
      await tester.pumpAndSettle();

      expect(tester.takeException(), isNull); // aucun « RenderFlex overflowed »
      expect(
        find.textContaining('Année 8', findRichText: true),
        findsOneWidget,
      );
      expect(
        find.textContaining('Le plan de trésorerie', findRichText: true),
        findsOneWidget,
      );
    },
  );

  testWidgets(
    'la colonne de lecture est centrée sur tablette et garde 16 px de marge sur téléphone',
    (tester) async {
      EdgeInsets? padding;
      Future<void> measure(Size size) async {
        tester.view.physicalSize = size;
        tester.view.devicePixelRatio = 1;
        await tester.pumpWidget(
          MaterialApp(
            home: Builder(
              builder: (context) {
                padding = readingPadding(context);
                return const SizedBox();
              },
            ),
          ),
        );
      }

      addTearDown(tester.view.reset);

      await measure(const Size(1200, 900)); // tablette paysage
      expect(padding!.left, 220); // (1200 − 760) / 2 : texte centré
      expect(padding!.right, 220);

      await measure(const Size(390, 800)); // téléphone
      expect(padding!.left, 16);
    },
  );
}
