import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../api/api_client.dart';
import '../models/billing.dart';
import '../state/session.dart';
import '../widgets/course_html.dart';

/// Frais de maintenance : situation de la période, numéros Mobile Money, déclaration d'un paiement.
class PaymentScreen extends StatefulWidget {
  const PaymentScreen({super.key});

  @override
  State<PaymentScreen> createState() => _PaymentScreenState();
}

class _PaymentScreenState extends State<PaymentScreen> {
  final _form = GlobalKey<FormState>();
  final _phone = TextEditingController();
  final _reference = TextEditingController();
  String? _operator;
  bool _sending = false;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _refresh());
  }

  @override
  void dispose() {
    _phone.dispose();
    _reference.dispose();
    super.dispose();
  }

  Future<void> _refresh() async {
    setState(() => _loading = true);
    await SessionScope.of(context).refreshFees();
    if (mounted) setState(() => _loading = false);
  }

  Future<void> _submit(FeeStatus fees) async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _sending = true;
      _error = null;
    });
    try {
      final message = await SessionScope.of(context).declarePayment(
        operator: _operator ?? fees.accounts.first.operator,
        payerPhone: _phone.text.trim(),
        reference: _reference.text.trim(),
      );
      _reference.clear();
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(message)));
      }
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } catch (_) {
      setState(() => _error = 'Impossible de joindre le serveur. Réessayez.');
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final fees = SessionScope.of(context).fees;
    return Scaffold(
      appBar: AppBar(title: const Text('Frais de maintenance')),
      body: fees == null
          ? Center(
              child: _loading
                  ? const CircularProgressIndicator()
                  : TextButton(
                      onPressed: _refresh,
                      child: const Text('Impossible de charger. Réessayer'),
                    ),
            )
          : RefreshIndicator(
              onRefresh: _refresh,
              child: ListView(
                padding: readingPadding(context, top: 16),
                children: fees.required
                    ? _content(context, fees)
                    : [const Text('Aucun frais n’est demandé pour le moment.')],
              ),
            ),
    );
  }

  List<Widget> _content(BuildContext context, FeeStatus fees) {
    final theme = Theme.of(context);
    final (Color bg, Color fg, String title) = switch (fees.state) {
      'paid' => (
        const Color(0xFFECFDF5),
        const Color(0xFF065F46),
        '✓ Vous êtes à jour',
      ),
      'pending' => (
        const Color(0xFFF0F9FF),
        const Color(0xFF075985),
        'Paiement en cours de vérification',
      ),
      'overdue' => (
        const Color(0xFFFEF2F2),
        const Color(0xFF991B1B),
        'Accès aux cours suspendu',
      ),
      _ => (
        const Color(0xFFFFFBEB),
        const Color(0xFF92400E),
        'Paiement à effectuer',
      ),
    };

    return [
      // Situation
      Container(
        padding: const EdgeInsets.all(16),
        decoration: BoxDecoration(
          color: bg,
          borderRadius: BorderRadius.circular(16),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              title,
              style: theme.textTheme.titleMedium?.copyWith(
                color: fg,
                fontWeight: FontWeight.w800,
              ),
            ),
            const SizedBox(height: 4),
            Text(
              '${fees.amount} ${fees.frequency} · ${fees.periodLabel}',
              style: TextStyle(color: fg),
            ),
            if (fees.message != null) ...[
              const SizedBox(height: 6),
              Text(fees.message!, style: TextStyle(color: fg)),
            ],
          ],
        ),
      ),
      const SizedBox(height: 20),

      // Étape 1 : envoyer l'argent
      Text(
        '1. Envoyez ${fees.amount} à l’un de ces numéros',
        style: theme.textTheme.titleSmall?.copyWith(
          fontWeight: FontWeight.w700,
        ),
      ),
      const SizedBox(height: 4),
      const Text(
        'Depuis le menu Mobile Money de votre opérateur. Gardez le SMS de confirmation : il contient la référence de la transaction.',
        style: TextStyle(color: Color(0xFF475569)),
      ),
      const SizedBox(height: 8),
      for (final account in fees.accounts)
        Card(
          child: ListTile(
            title: Text(
              account.number,
              style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800),
            ),
            subtitle: Text(
              [
                account.operator,
                if (account.name.isNotEmpty) 'Au nom de : ${account.name}',
              ].join('\n'),
            ),
            isThreeLine: account.name.isNotEmpty,
            trailing: IconButton(
              tooltip: 'Copier le numéro',
              icon: const Icon(Icons.copy),
              onPressed: () {
                Clipboard.setData(ClipboardData(text: account.number));
                ScaffoldMessenger.of(
                  context,
                ).showSnackBar(const SnackBar(content: Text('Numéro copié')));
              },
            ),
          ),
        ),
      if (fees.instructions.isNotEmpty) ...[
        const SizedBox(height: 8),
        Text(
          fees.instructions,
          style: const TextStyle(color: Color(0xFF334155)),
        ),
      ],
      const SizedBox(height: 24),

      // Étape 2 : déclarer
      Text(
        '2. Déclarez votre paiement',
        style: theme.textTheme.titleSmall?.copyWith(
          fontWeight: FontWeight.w700,
        ),
      ),
      const SizedBox(height: 8),
      if (!fees.canDeclare)
        const Text('Un paiement est déjà enregistré pour cette période.')
      else
        Form(
          key: _form,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              DropdownButtonFormField<String>(
                initialValue: _operator ?? fees.accounts.first.operator,
                isExpanded: true,
                decoration: const InputDecoration(
                  labelText: 'Numéro auquel vous avez envoyé l’argent',
                ),
                items: [
                  for (final a in fees.accounts)
                    DropdownMenuItem(
                      value: a.operator,
                      child: Text(
                        '${a.operator} — ${a.number}',
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                ],
                onChanged: (value) => setState(() => _operator = value),
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _phone,
                keyboardType: TextInputType.phone,
                decoration: const InputDecoration(
                  labelText: 'Votre numéro (celui qui a payé)',
                  hintText: 'Ex. : 0812345678',
                ),
                validator: (v) => (v == null || v.trim().length < 9)
                    ? 'Numéro de téléphone incomplet.'
                    : null,
              ),
              const SizedBox(height: 12),
              TextFormField(
                controller: _reference,
                textCapitalization: TextCapitalization.characters,
                decoration: const InputDecoration(
                  labelText: 'Référence de la transaction',
                  hintText: 'Code reçu par SMS',
                ),
                validator: (v) => (v == null || v.trim().length < 4)
                    ? 'Saisissez la référence reçue par SMS.'
                    : null,
              ),
              if (_error != null) ...[
                const SizedBox(height: 8),
                Text(_error!, style: const TextStyle(color: Color(0xFFB91C1C))),
              ],
              const SizedBox(height: 16),
              FilledButton(
                onPressed: _sending ? null : () => _submit(fees),
                style: FilledButton.styleFrom(
                  minimumSize: const Size.fromHeight(48),
                ),
                child: Text(_sending ? 'Envoi…' : 'Envoyer ma déclaration'),
              ),
            ],
          ),
        ),

      // Historique
      if (fees.payments.isNotEmpty) ...[
        const SizedBox(height: 28),
        Text(
          'Mes paiements',
          style: theme.textTheme.titleSmall?.copyWith(
            fontWeight: FontWeight.w700,
          ),
        ),
        const SizedBox(height: 8),
        for (final p in fees.payments)
          Card(
            child: ListTile(
              title: Text('${p.periodLabel} · ${p.amount}'),
              subtitle: Text(
                [
                  '${p.operator} · Réf. ${p.reference}',
                  if (p.reviewNote != null) 'Message : ${p.reviewNote}',
                ].join('\n'),
              ),
              trailing: Text(
                p.statusLabel,
                style: TextStyle(
                  fontWeight: FontWeight.w700,
                  color: switch (p.status) {
                    'approved' => const Color(0xFF047857),
                    'rejected' => const Color(0xFFB91C1C),
                    _ => const Color(0xFF0369A1),
                  },
                ),
              ),
            ),
          ),
      ],
    ];
  }
}
