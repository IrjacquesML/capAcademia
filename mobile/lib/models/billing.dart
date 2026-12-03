/// Identité, coordonnées et pied de page de la plateforme (définis par le super administrateur).
class PlatformInfo {
  const PlatformInfo({
    this.name = 'CapAcademia',
    this.tagline = '',
    this.logoUrl,
    this.footerText = '',
    this.footerCredit = 'Plateforme développée par ML DATA : +243982401411',
    this.contactEmail = '',
    this.contactPhone = '',
    this.privacyUrl = '',
  });

  final String name;
  final String tagline;
  final String? logoUrl;
  final String footerText;
  final String footerCredit;
  final String contactEmail;
  final String contactPhone;
  final String privacyUrl;

  factory PlatformInfo.fromJson(Map<String, dynamic> json) {
    final platform = json['platform'] as Map<String, dynamic>? ?? {};
    final footer = json['footer'] as Map<String, dynamic>? ?? {};
    final contact = json['contact'] as Map<String, dynamic>? ?? {};
    final name = platform['name']?.toString() ?? '';
    final logo = platform['logo_url']?.toString() ?? '';
    return PlatformInfo(
      name: name.isEmpty ? 'CapAcademia' : name,
      tagline: platform['tagline']?.toString() ?? '',
      logoUrl: logo.isEmpty ? null : logo,
      footerText: footer['text']?.toString() ?? '',
      footerCredit: footer['credit']?.toString() ?? '',
      contactEmail: contact['email']?.toString() ?? '',
      contactPhone: contact['phone']?.toString() ?? '',
      privacyUrl: json['privacy_url']?.toString() ?? '',
    );
  }

  /// Lignes du pied de page, dans l'ordre d'affichage (vides ignorées).
  List<String> get footerLines => [
    footerText,
    [contactEmail, contactPhone].where((s) => s.isNotEmpty).join(' · '),
    footerCredit,
  ].where((s) => s.isNotEmpty).toList();
}

/// Numéro Mobile Money qui reçoit les frais de maintenance.
class MobileMoneyAccount {
  const MobileMoneyAccount({
    required this.operator,
    required this.number,
    this.name = '',
  });

  final String operator;
  final String number;
  final String name;

  factory MobileMoneyAccount.fromJson(Map<String, dynamic> json) =>
      MobileMoneyAccount(
        operator: json['operator']?.toString() ?? '',
        number: json['number']?.toString() ?? '',
        name: json['name']?.toString() ?? '',
      );
}

class PaymentRecord {
  const PaymentRecord({
    required this.periodLabel,
    required this.amount,
    required this.operator,
    required this.reference,
    required this.status,
    required this.statusLabel,
    this.reviewNote,
  });

  final String periodLabel;
  final String amount;
  final String operator;
  final String reference;
  final String status;
  final String statusLabel;
  final String? reviewNote;

  factory PaymentRecord.fromJson(Map<String, dynamic> json) => PaymentRecord(
    periodLabel: json['period_label']?.toString() ?? '',
    amount: json['amount']?.toString() ?? '',
    operator: json['operator']?.toString() ?? '',
    reference: json['reference']?.toString() ?? '',
    status: json['status']?.toString() ?? '',
    statusLabel: json['status_label']?.toString() ?? '',
    reviewNote: (json['review_note']?.toString().isNotEmpty ?? false)
        ? json['review_note'].toString()
        : null,
  );
}

/// Situation de l'étudiant vis-à-vis des frais de maintenance (réponse de GET /api/payments).
class FeeStatus {
  const FeeStatus({
    required this.required,
    required this.state,
    required this.blocked,
    required this.amount,
    required this.frequency,
    required this.periodLabel,
    required this.canDeclare,
    required this.accounts,
    required this.payments,
    this.message,
    this.instructions = '',
    this.daysLeft,
  });

  /// Frais demandés à cet utilisateur (étudiant, frais activés).
  final bool required;

  /// not_required | paid | pending | due | overdue
  final String state;
  final bool blocked;
  final String amount;
  final String frequency;
  final String periodLabel;
  final bool canDeclare;
  final String? message;
  final String instructions;
  final int? daysLeft;
  final List<MobileMoneyAccount> accounts;
  final List<PaymentRecord> payments;

  /// Un rappel doit-il être affiché (à payer, en retard, en vérification) ?
  bool get needsAttention =>
      required && (state == 'due' || state == 'overdue' || state == 'pending');

  factory FeeStatus.fromJson(Map<String, dynamic> json) {
    final fees = json['fees'] as Map<String, dynamic>? ?? {};
    return FeeStatus(
      required: fees['required'] == true,
      state: fees['state']?.toString() ?? 'not_required',
      blocked: fees['blocked'] == true,
      amount: fees['amount']?.toString() ?? '',
      frequency: fees['frequency']?.toString() ?? '',
      periodLabel: fees['period_label']?.toString() ?? '',
      canDeclare: fees['can_declare'] == true,
      message: fees['message']?.toString(),
      instructions: fees['instructions']?.toString() ?? '',
      daysLeft: fees['days_left'] as int?,
      accounts: (json['accounts'] as List? ?? [])
          .whereType<Map<String, dynamic>>()
          .map(MobileMoneyAccount.fromJson)
          .toList(),
      payments: (json['payments'] as List? ?? [])
          .whereType<Map<String, dynamic>>()
          .map(PaymentRecord.fromJson)
          .toList(),
    );
  }
}
