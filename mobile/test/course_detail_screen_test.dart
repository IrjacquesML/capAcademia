import 'dart:convert';

import 'package:capacademia_mobile/api/api_client.dart';
import 'package:capacademia_mobile/screens/course_detail_screen.dart';
import 'package:capacademia_mobile/state/session.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

/// Réponse de l'API pour un cours de deux chapitres suivis de l'interrogation générale et de l'examen.
Map<String, dynamic> _course({required bool chapterTwoRead}) => {
  'course': {
    'id': 1,
    'title': 'Cours d’Entreprenariat',
    'layout': 'document',
    'sections': [],
    'chapters': [
      {
        'id': 11,
        'title': 'Thème 1 : L’entreprise',
        'position': 1,
        'is_unlocked': true,
        'has_quiz': false,
        'read': true,
        'completed': false,
        'quiz_submitted': false,
        'is_final': false,
        'content_html': '<p>Contenu du thème 1.</p>',
      },
      {
        'id': 12,
        'title': 'Thème 2 : L’environnement',
        'position': 2,
        'is_unlocked': true,
        'has_quiz': false,
        'read': chapterTwoRead,
        'completed': false,
        'quiz_submitted': false,
        'is_final': false,
        'content_html': '<p>Contenu du thème 2.</p>',
      },
      {
        'id': 13,
        'title': 'Interrogation générale',
        'position': 3,
        'is_unlocked': chapterTwoRead,
        'has_quiz': true,
        'read': false,
        'completed': false,
        'quiz_submitted': false,
        'is_final': true,
        'final_type': 'interrogation',
      },
      {
        'id': 14,
        'title': 'Examen final',
        'position': 4,
        'is_unlocked': false,
        'has_quiz': true,
        'read': false,
        'completed': false,
        'quiz_submitted': false,
        'is_final': true,
        'final_type': 'examen',
      },
    ],
  },
};

void main() {
  testWidgets(
    'le cours s’affiche en entier ; la lecture s’enregistre seule ; les évaluations viennent après',
    (tester) async {
      final reads = <String>[];
      var chapterTwoRead = false;
      final client = MockClient((request) async {
        if (request.method == 'POST' && request.url.path.endsWith('/read')) {
          reads.add(request.url.path);
          chapterTwoRead = true;
          return http.Response(
            jsonEncode({'read': true}),
            200,
            headers: {'content-type': 'application/json'},
          );
        }
        return http.Response(
          jsonEncode(_course(chapterTwoRead: chapterTwoRead)),
          200,
          headers: {'content-type': 'application/json; charset=utf-8'},
        );
      });
      final controller = SessionController(
        api: ApiClient(baseUrl: 'https://exemple.test', httpClient: client),
      );

      await tester.pumpWidget(
        MaterialApp(
          home: SessionScope(
            controller: controller,
            child: const CourseDetailScreen(courseId: 1),
          ),
        ),
      );
      await tester.pumpAndSettle();

      // Tout le contenu, dans l'ordre, puis les évaluations finales (verrouillées tant que tout n'est pas lu).
      expect(
        find.textContaining('Contenu du thème 1.', findRichText: true),
        findsOneWidget,
      );
      expect(
        find.textContaining('Contenu du thème 2.', findRichText: true),
        findsOneWidget,
      );
      expect(find.text('★ Interrogation générale'), findsOneWidget);
      expect(
        find.text('🔒 S’ouvre quand tout le cours est fait.'),
        findsOneWidget,
      );
      expect(
        find.text('🔒 S’ouvre après l’interrogation générale.'),
        findsOneWidget,
      );
      expect(find.text('Marquer comme lu'), findsNothing);

      // Le contenu tient à l'écran : la fin du thème 2 reste visible 2 s → lecture envoyée seule, une fois.
      await tester.pump(const Duration(seconds: 3));
      await tester.pumpAndSettle();
      expect(reads, ['/api/courses/1/chapters/12/read']);

      // Tout est lu : le cours est rechargé et l'interrogation générale s'ouvre.
      expect(find.text('Commencer'), findsOneWidget);
      expect(
        find.text('🔒 S’ouvre quand tout le cours est fait.'),
        findsNothing,
      );
    },
  );
}
