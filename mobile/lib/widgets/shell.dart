import 'package:flutter/material.dart';

import '../screens/courses_screen.dart';
import '../screens/home_screen.dart';
import '../screens/payment_screen.dart';
import '../screens/profile_screen.dart';
import '../screens/progress_screen.dart';
import '../state/session.dart';
import 'brand.dart';
import 'user_avatar.dart';

class StudentShell extends StatefulWidget {
  const StudentShell({super.key});

  @override
  State<StudentShell> createState() => _StudentShellState();
}

class _StudentShellState extends State<StudentShell> {
  int index = 0;

  @override
  Widget build(BuildContext context) {
    final session = SessionScope.of(context);
    final user = session.user;
    final fees = session.fees;
    return Scaffold(
      appBar: AppBar(title: const Brand(), actions: const [SizedBox(width: 8)]),
      body: Column(
        children: [
          // Rappel des frais de maintenance (à payer, en retard, en vérification).
          if (fees != null && fees.needsAttention)
            _FeeBanner(message: fees.message ?? '', state: fees.state),
          Expanded(
            child: IndexedStack(
              index: index,
              children: const [
                HomeScreen(),
                CoursesScreen(),
                ProgressScreen(),
                ProfileScreen(),
              ],
            ),
          ),
        ],
      ),
      bottomNavigationBar: NavigationBar(
        selectedIndex: index,
        onDestinationSelected: (value) => setState(() => index = value),
        destinations: [
          const NavigationDestination(
            icon: Icon(Icons.home_outlined),
            selectedIcon: Icon(Icons.home),
            label: 'Accueil',
          ),
          const NavigationDestination(
            icon: Icon(Icons.menu_book_outlined),
            selectedIcon: Icon(Icons.menu_book),
            label: 'Mes cours',
          ),
          const NavigationDestination(
            icon: Icon(Icons.insights_outlined),
            selectedIcon: Icon(Icons.insights),
            label: 'Progression',
          ),
          // La photo de profil remplace l'icône du menu (icône par défaut si pas de session).
          NavigationDestination(
            icon: user == null
                ? const Icon(Icons.person_outline)
                : UserAvatar(user: user, radius: 12),
            selectedIcon: user == null
                ? const Icon(Icons.person)
                : DecoratedBox(
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      border: Border.all(
                        color: const Color(0xFF3730A3),
                        width: 2,
                      ),
                    ),
                    child: UserAvatar(user: user, radius: 12),
                  ),
            label: 'Profil',
          ),
        ],
      ),
    );
  }
}

class _FeeBanner extends StatelessWidget {
  const _FeeBanner({required this.message, required this.state});

  final String message;
  final String state;

  @override
  Widget build(BuildContext context) {
    final (Color bg, Color fg) = switch (state) {
      'overdue' => (const Color(0xFFFEF2F2), const Color(0xFF991B1B)),
      'pending' => (const Color(0xFFF0F9FF), const Color(0xFF075985)),
      _ => (const Color(0xFFFFFBEB), const Color(0xFF92400E)),
    };
    return Material(
      color: bg,
      child: SafeArea(
        bottom: false,
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 8, 8, 8),
          child: Row(
            children: [
              Expanded(
                child: Text(
                  message,
                  style: TextStyle(color: fg, fontWeight: FontWeight.w600),
                ),
              ),
              if (state != 'pending')
                FilledButton(
                  onPressed: () => Navigator.of(context).push(
                    MaterialPageRoute(builder: (_) => const PaymentScreen()),
                  ),
                  child: const Text('Payer'),
                ),
            ],
          ),
        ),
      ),
    );
  }
}
