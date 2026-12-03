import 'package:flutter/material.dart';

import '../screens/courses_screen.dart';
import '../screens/home_screen.dart';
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
    final user = SessionScope.of(context).user;
    return Scaffold(
      appBar: AppBar(
        title: const Brand(),
        actions: const [SizedBox(width: 8)],
      ),
      body: IndexedStack(
        index: index,
        children: const [
          HomeScreen(),
          CoursesScreen(),
          ProgressScreen(),
          ProfileScreen(),
        ],
      ),
      bottomNavigationBar: NavigationBar(
        selectedIndex: index,
        onDestinationSelected: (value) => setState(() => index = value),
        destinations: [
          const NavigationDestination(icon: Icon(Icons.home_outlined), selectedIcon: Icon(Icons.home), label: 'Accueil'),
          const NavigationDestination(icon: Icon(Icons.menu_book_outlined), selectedIcon: Icon(Icons.menu_book), label: 'Mes cours'),
          const NavigationDestination(icon: Icon(Icons.insights_outlined), selectedIcon: Icon(Icons.insights), label: 'Progression'),
          // La photo de profil remplace l'icône du menu (icône par défaut si pas de session).
          NavigationDestination(
            icon: user == null ? const Icon(Icons.person_outline) : UserAvatar(user: user, radius: 12),
            selectedIcon: user == null
                ? const Icon(Icons.person)
                : DecoratedBox(
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      border: Border.all(color: const Color(0xFF3730A3), width: 2),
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
