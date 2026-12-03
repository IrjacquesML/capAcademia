import 'package:flutter_test/flutter_test.dart';

import 'package:capacademia_mobile/models/billing.dart';

void main() {
  test(
    'le statut des frais renvoyé par GET /api/payments est lu correctement',
    () {
      final fees = FeeStatus.fromJson({
        'fees': {
          'required': true,
          'state': 'overdue',
          'blocked': true,
          'amount': '1 000 FC',
          'frequency': 'par mois',
          'period_label': 'mars 2026',
          'days_left': null,
          'can_declare': true,
          'message': 'Accès aux cours suspendu.',
          'instructions': '',
        },
        'accounts': [
          {
            'operator': 'M-Pesa (Vodacom)',
            'number': '0812345678',
            'name': 'HEC-KIN',
          },
        ],
        'payments': [
          {
            'period_label': 'février 2026',
            'amount': '1 000 FC',
            'operator': 'M-Pesa',
            'reference': 'ABC',
            'status': 'rejected',
            'status_label': 'Refusé',
            'review_note': 'Introuvable',
          },
        ],
      });

      expect(fees.blocked, isTrue);
      expect(fees.needsAttention, isTrue);
      expect(fees.accounts.single.number, '0812345678');
      expect(fees.payments.single.reviewNote, 'Introuvable');
    },
  );

  test('frais non demandés : aucun rappel', () {
    final fees = FeeStatus.fromJson({
      'fees': {'required': false, 'state': 'not_required'},
    });
    expect(fees.needsAttention, isFalse);
  });

  test(
    'pied de page : texte, coordonnées puis concepteur, lignes vides ignorées',
    () {
      final info = PlatformInfo.fromJson({
        'platform': {'name': 'Campus HEC', 'logo_url': ''},
        'footer': {'text': '', 'credit': 'Développé par ML DATA'},
        'contact': {'email': 'contact@example.org', 'phone': ''},
      });

      expect(info.name, 'Campus HEC');
      expect(info.logoUrl, isNull);
      expect(info.footerLines, [
        'contact@example.org',
        'Développé par ML DATA',
      ]);
    },
  );
}
