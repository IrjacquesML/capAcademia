import 'dart:async';

import 'package:flutter/material.dart';

import '../api/api_client.dart';
import '../models/models.dart';
import '../state/session.dart';
import '../widgets/course_html.dart';
import 'chapter_screen.dart';

/// Le cours s'affiche EN ENTIER, d'un seul tenant (plus de progression chapitre par chapitre) :
/// sommaire, parties (introduction, chapitres, conclusion), puis l'interrogation générale et l'examen.
///
/// La lecture de chaque chapitre est enregistrée automatiquement dès qu'il reste à l'écran 1,5 s.
/// L'interrogation générale s'ouvre quand tout le cours est lu ; l'examen, quand elle a été soumise.
/// Une interrogation de chapitre, si elle existe, s'ouvre depuis le bas du chapitre.
class CourseDetailScreen extends StatefulWidget {
  const CourseDetailScreen({super.key, required this.courseId});

  final int courseId;

  @override
  State<CourseDetailScreen> createState() => _CourseDetailScreenState();
}

class _CourseDetailScreenState extends State<CourseDetailScreen> {
  CourseCard? course;
  String? error;
  bool loading = true;

  final ScrollController _scroll = ScrollController();
  final Map<int, GlobalKey> _chapterTop = {};
  final Map<int, GlobalKey> _chapterEnd = {};
  final Map<int, Timer> _dwell = {};
  final Set<int> _readNow = {};
  final Set<int> _sending = {};

  @override
  void initState() {
    super.initState();
    _scroll.addListener(_checkChapterEnds);
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  @override
  void dispose() {
    for (final timer in _dwell.values) {
      timer.cancel();
    }
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() {
      loading = course == null;
      error = null;
    });
    try {
      final json = await SessionScope.of(context).api
          .get('/courses/${widget.courseId}');
      setState(
        () => course = CourseCard.fromJson(
          json['course'] as Map<String, dynamic>,
        ),
      );
      WidgetsBinding.instance.addPostFrameCallback((_) => _checkChapterEnds());
    } on ApiException catch (e) {
      setState(() => error = e.message);
    } finally {
      if (mounted) {
        setState(() => loading = false);
      }
    }
  }

  bool _isRead(ChapterSummary c) => c.read || _readNow.contains(c.id);

  /// Chapitre de contenu « fait » : lu, ou son interrogation envoyée.
  bool _isDone(ChapterSummary c) => _isRead(c) || c.quizSubmitted;

  /// Chapitre (une partie au moins) visible depuis 1,5 s → lecture envoyée (une seule fois).
  void _checkChapterEnds() {
    final data = course;
    if (!mounted || data == null) return;
    final height = MediaQuery.of(context).size.height;

    for (final chapter in data.chapters) {
      if (chapter.isFinal ||
          _isRead(chapter) ||
          _sending.contains(chapter.id)) {
        continue;
      }
      final top =
          _chapterTop[chapter.id]?.currentContext?.findRenderObject()
              as RenderBox?;
      final end =
          _chapterEnd[chapter.id]?.currentContext?.findRenderObject()
              as RenderBox?;
      if (top == null || !top.attached || end == null || !end.attached) {
        continue;
      }
      final startY = top.localToGlobal(Offset.zero).dy;
      final endY = end.localToGlobal(Offset.zero).dy;
      if (startY < height && endY > 0) {
        _dwell[chapter.id] ??= Timer(
          const Duration(milliseconds: 1500),
          () => _markRead(chapter),
        );
      } else {
        _dwell.remove(chapter.id)?.cancel();
      }
    }
  }

  Future<void> _markRead(ChapterSummary chapter) async {
    _dwell.remove(chapter.id);
    if (!mounted || _sending.contains(chapter.id) || _isRead(chapter)) return;
    _sending.add(chapter.id);
    try {
      await SessionScope.of(context).api
          .post('/courses/${widget.courseId}/chapters/${chapter.id}/read');
      if (!mounted) return;
      setState(() => _readNow.add(chapter.id));
      // Tout le cours est lu : l'interrogation générale peut s'ouvrir.
      final content = course!.chapters.where((c) => !c.isFinal);
      if (content.every(_isDone)) {
        await _load();
      }
    } on ApiException {
      // Réseau indisponible : nouvel essai au prochain passage sur la fin du chapitre.
    } finally {
      _sending.remove(chapter.id);
    }
  }

  Future<void> _open(ChapterSummary chapter) async {
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) =>
            ChapterScreen(courseId: widget.courseId, chapterId: chapter.id),
      ),
    );
    if (mounted) await _load();
  }

  void _goTo(int chapterId) {
    final target = _chapterTop[chapterId]?.currentContext;
    if (target != null) {
      Scrollable.ensureVisible(
        target,
        duration: const Duration(milliseconds: 350),
        alignment: 0.02,
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(course?.title ?? 'Cours')),
      body: loading
          ? const Center(child: CircularProgressIndicator())
          : error != null
          ? Center(child: Text(error!))
          : RefreshIndicator(
              onRefresh: _load,
              // Colonne entière (et non liste paresseuse) : le sommaire peut atteindre tout chapitre.
              child: SingleChildScrollView(
                controller: _scroll,
                physics: const AlwaysScrollableScrollPhysics(),
                // Colonne de lecture centrée (tablette, grand écran).
                padding: readingPadding(context),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: _buildDocument(context),
                ),
              ),
            ),
    );
  }

  List<Widget> _buildDocument(BuildContext context) {
    final data = course!;
    final theme = Theme.of(context);
    final sections = {for (final s in data.sections) s.id: s};
    final content = data.chapters.where((c) => !c.isFinal).toList();
    final finals = data.chapters.where((c) => c.isFinal).toList();
    final base = Uri.parse(SessionScope.of(context).api.baseUrl);
    final done = content.where(_isDone).length;

    final widgets = <Widget>[
      if (data.description != null) ...[
        Text(
          data.description!,
          style: const TextStyle(color: Color(0xFF475569), height: 1.5),
        ),
        const SizedBox(height: 12),
      ],
      // Sommaire : toucher un chapitre fait défiler jusqu'à lui.
      Card(
        child: ExpansionTile(
          title: const Text(
            'Sommaire',
            style: TextStyle(fontWeight: FontWeight.w700),
          ),
          subtitle: Text('$done / ${content.length} chapitre(s) faits'),
          childrenPadding: const EdgeInsets.only(bottom: 8),
          children: [
            for (final c in content)
              ListTile(
                dense: true,
                minVerticalPadding: 10,
                title: Text(c.title),
                leading: Icon(
                  _isDone(c) ? Icons.check_circle : Icons.circle_outlined,
                  size: 18,
                  color: const Color(0xFF4F46E5),
                ),
                onTap: () => _goTo(c.id),
              ),
            for (final f in finals)
              ListTile(
                dense: true,
                title: Text('★ ${f.title}'),
                onTap: () => _goTo(f.id),
              ),
          ],
        ),
      ),
      const SizedBox(height: 8),
    ];

    for (var i = 0; i < content.length; i++) {
      final chapter = content[i];
      final section = sections[chapter.sectionId];
      final previous = i > 0 ? content[i - 1].sectionId : null;
      final next = i + 1 < content.length ? content[i + 1].sectionId : null;

      if (section != null && (i == 0 || previous != section.id)) {
        widgets.add(
          Padding(
            padding: const EdgeInsets.only(top: 20, bottom: 6),
            child: Text(
              section.title,
              style: theme.textTheme.titleLarge?.copyWith(
                fontWeight: FontWeight.w800,
              ),
            ),
          ),
        );
        if (section.introductionHtml != null) {
          widgets.add(
            CourseHtml(html: section.introductionHtml!, baseUrl: base),
          );
        }
      }

      final top = _chapterTop.putIfAbsent(chapter.id, GlobalKey.new);
      final end = _chapterEnd.putIfAbsent(chapter.id, GlobalKey.new);
      widgets
        ..add(
          Padding(
            key: top,
            padding: const EdgeInsets.only(top: 22, bottom: 8),
            child: Text(
              chapter.title,
              style: theme.textTheme.titleMedium?.copyWith(
                fontWeight: FontWeight.w800,
                color: const Color(0xFF121A3F),
              ),
            ),
          ),
        )
        ..add(CourseHtml(html: chapter.contentHtml ?? '', baseUrl: base))
        ..add(SizedBox(key: end, height: 1))
        ..add(_chapterFooter(chapter));

      if (section?.conclusionHtml != null && next != section!.id) {
        widgets.add(CourseHtml(html: section.conclusionHtml!, baseUrl: base));
      }
    }

    // Évaluations de fin de cours, dans l'ordre : chacune s'ouvre quand tout ce qui la précède est fait.
    for (final f in finals) {
      widgets.add(
        Card(
          key: _chapterTop.putIfAbsent(f.id, GlobalKey.new),
          margin: const EdgeInsets.only(top: 20),
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  '★ ${f.title}',
                  style: theme.textTheme.titleMedium?.copyWith(
                    fontWeight: FontWeight.w800,
                  ),
                ),
                const SizedBox(height: 6),
                const Text(
                  'Elle porte sur l’ensemble du cours. Les questions changent à chaque tentative.',
                  style: TextStyle(color: Color(0xFF64748B)),
                ),
                const SizedBox(height: 12),
                if (f.isUnlocked)
                  FilledButton(
                    onPressed: () => _open(f),
                    child: Text(
                      f.quizSubmitted
                          ? 'Voir mon résultat ou recommencer'
                          : 'Commencer',
                    ),
                  )
                else
                  Text(
                    f.finalType == 'examen'
                        ? '🔒 S’ouvre après l’interrogation générale.'
                        : '🔒 S’ouvre quand tout le cours est fait.',
                    style: const TextStyle(color: Color(0xFF64748B)),
                  ),
              ],
            ),
          ),
        ),
      );
    }

    return widgets;
  }

  Widget _chapterFooter(ChapterSummary chapter) {
    final read = _isRead(chapter);
    return Container(
      margin: const EdgeInsets.only(top: 12),
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
      decoration: BoxDecoration(
        color: const Color(0xFFEEF3FF),
        borderRadius: BorderRadius.circular(12),
      ),
      child: chapter.hasQuiz
          ? Row(
              children: [
                Expanded(
                  child: Text(
                    chapter.quizSubmitted
                        ? '✓ Interrogation du chapitre envoyée'
                        : 'Interrogation du chapitre',
                    style: TextStyle(
                      fontWeight: FontWeight.w600,
                      color: chapter.quizSubmitted
                          ? const Color(0xFF047857)
                          : const Color(0xFF1F3083),
                    ),
                  ),
                ),
                TextButton(
                  onPressed: () => _open(chapter),
                  child: Text(
                    chapter.quizSubmitted ? 'Voir ou refaire' : 'Passer',
                  ),
                ),
              ],
            )
          : Text(
              read ? '✓ Chapitre lu' : 'La lecture s’enregistre automatiquement à la fin du chapitre.',
              style: TextStyle(
                color: read ? const Color(0xFF047857) : const Color(0xFF64748B),
                fontWeight: read ? FontWeight.w600 : FontWeight.normal,
              ),
            ),
    );
  }
}
