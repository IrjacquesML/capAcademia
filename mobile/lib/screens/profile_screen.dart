import 'package:flutter/material.dart';

import '../api/api_client.dart';
import '../state/session.dart';
import '../widgets/user_avatar.dart';
import 'payment_screen.dart';

class ProfileScreen extends StatelessWidget {
  const ProfileScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final session = SessionScope.of(context);
    final user = session.user;
    if (user == null) {
      return const SizedBox.shrink();
    }
    final fees = session.fees;
    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Text(
          'Profil',
          style: Theme.of(context).textTheme.headlineSmall
              ?.copyWith(fontWeight: FontWeight.w700),
        ),
        const SizedBox(height: 16),
        Card(
          child: ListTile(
            leading: UserAvatar(user: user, radius: 28),
            title: Text(user.name),
            subtitle: Text(
              '${user.email}\n${user.roleLabel}\n${user.academicLine}',
            ),
            isThreeLine: true,
          ),
        ),
        if (fees != null && fees.required)
          Card(
            child: ListTile(
              leading: const Icon(Icons.payments_outlined),
              title: const Text('Frais de maintenance'),
              subtitle: Text(switch (fees.state) {
                'paid' => '${fees.periodLabel} : payés ✓',
                'pending' => '${fees.periodLabel} : en cours de vérification',
                'overdue' => '${fees.periodLabel} : impayés — cours suspendus',
                _ => '${fees.periodLabel} : ${fees.amount} à payer',
              }),
              trailing: const Icon(Icons.chevron_right),
              onTap: () => Navigator.of(
                context,
              ).push(MaterialPageRoute(builder: (_) => const PaymentScreen())),
            ),
          ),
        if (user.role != 'student')
          const Padding(
            padding: EdgeInsets.only(top: 12),
            child: Text(
              'L’administration se fait sur le site web CapAcademia.',
            ),
          ),
        const SizedBox(height: 24),
        OutlinedButton(
          onPressed: session.logout,
          child: const Text('Déconnexion'),
        ),
        if (user.role != 'super_admin') ...[
          const SizedBox(height: 32),
          TextButton(
            style: TextButton.styleFrom(
              foregroundColor: const Color(0xFFB91C1C),
            ),
            onPressed: () => _confirmDeletion(context),
            child: const Text('Supprimer mon compte'),
          ),
        ],
      ],
    );
  }

  Future<void> _confirmDeletion(BuildContext context) async {
    final session = SessionScope.of(context);
    final password = TextEditingController();
    String? error;
    var sending = false;

    await showDialog<void>(
      context: context,
      builder: (dialogContext) => StatefulBuilder(
        builder: (dialogContext, setState) => AlertDialog(
          title: const Text('Supprimer mon compte'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text(
                'Votre compte, votre progression, vos résultats et vos brevets seront effacés définitivement. '
                'Les paiements déjà effectués restent enregistrés pour la comptabilité.',
              ),
              const SizedBox(height: 12),
              TextField(
                controller: password,
                obscureText: true,
                autofocus: true,
                decoration: InputDecoration(
                  labelText: 'Votre mot de passe, pour confirmer',
                  errorText: error,
                ),
              ),
            ],
          ),
          actions: [
            TextButton(
              onPressed: sending
                  ? null
                  : () => Navigator.of(dialogContext).pop(),
              child: const Text('Annuler'),
            ),
            FilledButton(
              style: FilledButton.styleFrom(
                backgroundColor: const Color(0xFFB91C1C),
              ),
              onPressed: sending
                  ? null
                  : () async {
                      setState(() {
                        sending = true;
                        error = null;
                      });
                      try {
                        await session.deleteAccount(password.text);
                        if (dialogContext.mounted)
                          Navigator.of(dialogContext).pop();
                      } on ApiException catch (e) {
                        setState(() {
                          error = e.message;
                          sending = false;
                        });
                      } catch (_) {
                        setState(() {
                          error = 'Impossible de joindre le serveur.';
                          sending = false;
                        });
                      }
                    },
              child: Text(
                sending ? 'Suppression…' : 'Supprimer définitivement',
              ),
            ),
          ],
        ),
      ),
    );
    password.dispose();
  }
}
