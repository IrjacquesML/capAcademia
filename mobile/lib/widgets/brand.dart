import 'package:flutter/material.dart';

import '../state/session.dart';

class Brand extends StatelessWidget {
  const Brand({
    super.key,
    this.light = false,
    this.large = false,
    this.stacked = false,
  });

  final bool light;
  final bool large;
  final bool stacked;

  @override
  Widget build(BuildContext context) {
    // Nom et logo définis par le super administrateur (logo d'origine hors ligne ou en cas d'erreur).
    final platform = SessionScope.of(context).platform;
    final height = large ? 72.0 : 40.0;
    final fallback = Image.asset('assets/logo-hec-kin.jpg', height: height);
    final logo =
        platform.logoUrl == null ||
            platform.logoUrl!.endsWith('/images/logo-hec-kin.jpg')
        ? fallback
        : Image.network(
            platform.logoUrl!,
            height: height,
            fit: BoxFit.contain,
            errorBuilder: (_, _, _) => fallback,
          );
    final name = Text(
      platform.name,
      style: TextStyle(
        fontSize: large ? 22 : 16,
        fontWeight: FontWeight.w600,
        color: light ? const Color(0xFFE0E7FF) : const Color(0xFF4338CA),
      ),
    );

    if (stacked) {
      return Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.center,
        children: [logo, const SizedBox(height: 8), name],
      );
    }

    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [logo, const SizedBox(width: 10), name],
    );
  }
}
