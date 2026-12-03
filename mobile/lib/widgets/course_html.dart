import 'package:flutter/material.dart';
import 'package:flutter_widget_from_html_core/flutter_widget_from_html_core.dart';

import '../models/models.dart';

/// Contenu d'un chapitre, mis en forme comme sur le site : titres, gras, italique, couleurs,
/// listes, tableaux (défilables s'ils sont trop larges), images, liens.
/// Le HTML vient du serveur, déjà assaini et adapté à la lecture sur écran.
///
/// Avec [sections], un sommaire « Dans ce chapitre » est affiché au-dessus : chaque entrée fait
/// défiler jusqu'à l'intertitre correspondant (ancre `#id`).
class CourseHtml extends StatelessWidget {
  const CourseHtml({
    super.key,
    required this.html,
    this.sections = const [],
    this.baseUrl,
  });

  final String html;
  final List<ChapterSection> sections;

  /// Adresse du serveur, pour les images enregistrées avec un chemin relatif (« /storage/… »).
  final Uri? baseUrl;

  static const _ink = Color(0xFF1E2540);
  static const _indigo = Color(0xFF1F3083);

  @override
  Widget build(BuildContext context) {
    // Le sommaire fait partie du même document HTML : ses liens #ancre défilent dans la page.
    final toc = sections.length < 2
        ? ''
        : '<div class="toc"><p class="toc-title">Dans ce chapitre</p><ul>'
              '${sections.map((s) => '<li class="lvl${s.level}"><a href="#${s.id}">${_escape(s.text)}</a></li>').join()}'
              '</ul></div>';

    return SelectionArea(
      child: HtmlWidget(
        '$toc$html',
        baseUrl: baseUrl,
        textStyle: const TextStyle(fontSize: 16.5, height: 1.6, color: _ink),
        customStylesBuilder: (element) {
          // Texte justifié, sauf si Word a choisi un autre alignement (centré, à droite…).
          final inline = (element.attributes['style'] ?? '').toLowerCase();
          final justify =
              inline.contains('text-align') && !inline.contains('justify')
              ? const <String, String>{}
              : const {'text-align': 'justify'};
          switch (element.localName) {
            case 'h2':
              return {
                'font-size': '1.35em',
                'font-weight': '800',
                'margin': '1.2em 0 0.5em',
                'color': '#121A3F',
              };
            case 'h3':
              return {
                'font-size': '1.2em',
                'font-weight': '700',
                'margin': '1.3em 0 0.4em',
                'color': '#1F3083',
              };
            case 'h4':
              return {
                'font-size': '1.07em',
                'font-weight': '700',
                'margin': '1.1em 0 0.3em',
                'color': '#26357A',
              };
            case 'h5':
            case 'h6':
              return {
                'font-size': '1em',
                'font-weight': '600',
                'margin': '1em 0 0.3em',
              };
            case 'p':
              if (element.classes.contains('toc-title'))
                return {
                  'font-weight': '700',
                  'color': '#1F3083',
                  'margin': '0 0 0.3em 0',
                };
              return {'margin': '0.6em 0', ...justify};
            case 'table':
              return {'border-collapse': 'collapse', 'margin': '0.8em 0'};
            case 'th':
              return {
                'border': '1px solid #CBD5E1',
                'padding': '6px 8px',
                'background-color': '#EEF3FF',
                'font-weight': '700',
              };
            case 'td':
              return {
                'border': '1px solid #CBD5E1',
                'padding': '6px 8px',
                'vertical-align': 'top',
              };
            case 'blockquote':
              return {
                'border-left': '4px solid #F8B821',
                'background-color': '#FFFAEB',
                'padding': '8px 12px',
                'margin': '0.8em 0',
              };
            case 'div':
              if (element.classes.contains('toc')) {
                return {
                  'background-color': '#F5F7FF',
                  'border': '1px solid #E0E7FF',
                  'padding': '10px 14px',
                  'margin': '0 0 1em 0',
                };
              }
              return null;
            case 'li':
              if (element.classes.contains('lvl4'))
                return {'margin-left': '1em', 'font-size': '0.95em'};
              if (element.classes.isNotEmpty)
                return null; // entrées du sommaire
              return justify;
          }
          return null;
        },
        onLoadingBuilder: (context, element, progress) =>
            const Center(child: CircularProgressIndicator()),
        onErrorBuilder: (context, element, error) => const Text(
          'Contenu partiellement illisible.',
          style: TextStyle(color: _indigo),
        ),
      ),
    );
  }

  static String _escape(String text) => text
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;');
}

/// Marges d'une colonne de lecture CENTRÉE : au plus ~760 px de texte, centré sur tablette et grand écran,
/// 16 px de marge sur téléphone.
EdgeInsets readingPadding(
  BuildContext context, {
  double top = 12,
  double bottom = 32,
}) {
  const maxWidth = 760.0;
  final width = MediaQuery.sizeOf(context).width;
  final side = width > maxWidth + 32 ? (width - maxWidth) / 2 : 16.0;
  return EdgeInsets.fromLTRB(side, top, side, bottom);
}
