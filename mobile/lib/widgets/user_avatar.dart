import 'package:flutter/material.dart';

import '../models/models.dart';

/// Photo de profil de l'utilisateur, ou ses initiales si aucune photo (ou si elle ne charge pas).
class UserAvatar extends StatelessWidget {
  const UserAvatar({super.key, required this.user, this.radius = 20});

  final UserAccount user;
  final double radius;

  String get _initials {
    const titles = {'prof', 'dr', 'm', 'mme'};
    final parts = user.name
        .trim()
        .split(RegExp(r'\s+'))
        .where(
          (p) =>
              p.isNotEmpty &&
              !titles.contains(p.toLowerCase().replaceAll('.', '')),
        )
        .take(2)
        .map((p) => p.substring(0, 1).toUpperCase())
        .join();
    return parts.isEmpty ? '?' : parts;
  }

  @override
  Widget build(BuildContext context) {
    final fallback = CircleAvatar(
      radius: radius,
      backgroundColor: const Color(0xFF3730A3),
      child: Text(
        _initials,
        style: TextStyle(
          color: Colors.white,
          fontWeight: FontWeight.w700,
          fontSize: radius * 0.7,
        ),
      ),
    );

    final url = user.photoUrl;
    if (url == null) {
      return fallback;
    }

    return ClipOval(
      child: Image.network(
        url,
        width: radius * 2,
        height: radius * 2,
        fit: BoxFit.cover,
        errorBuilder: (context, error, stackTrace) => fallback,
      ),
    );
  }
}
