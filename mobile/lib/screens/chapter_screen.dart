import 'dart:async';

import 'package:flutter/material.dart';

import '../api/api_client.dart';
import '../models/models.dart';
import '../state/session.dart';
import '../widgets/course_html.dart';
import 'quiz_result_screen.dart';

class ChapterScreen extends StatefulWidget {
  const ChapterScreen({
    super.key,
    required this.courseId,
    required this.chapterId,
  });

  final int courseId;
  final int chapterId;

  @override
  State<ChapterScreen> createState() => _ChapterScreenState();
}

class _ChapterScreenState extends State<ChapterScreen> {
  ChapterDetail? chapter;
  String? error;
  bool loading = true;
  bool saving = false;
  final Map<int, dynamic> answers = {};

  // Lecture enregistrée AUTOMATIQUEMENT (aucun bouton) : quand la fin du contenu reste visible 2 s.
  final ScrollController _scroll = ScrollController();
  final GlobalKey _contentEnd = GlobalKey();
  Timer? _dwell;
  bool _readSent = false;
  bool _readNow = false;

  @override
  void initState() {
    super.initState();
    _scroll.addListener(_checkContentEnd);
    WidgetsBinding.instance.addPostFrameCallback((_) => _load());
  }

  @override
  void dispose() {
    _dwell?.cancel();
    _scroll.dispose();
    super.dispose();
  }

  /// La fin du contenu est-elle à l'écran ? Si oui depuis 2 s, la lecture est envoyée.
  void _checkContentEnd() {
    final item = chapter;
    if (!mounted ||
        item == null ||
        item.isFinal ||
        item.read ||
        _readNow ||
        _readSent) {
      return;
    }
    final box = _contentEnd.currentContext?.findRenderObject() as RenderBox?;
    if (box == null || !box.attached) return;
    final y = box.localToGlobal(Offset.zero).dy;
    final visible = y > 0 && y < MediaQuery.of(context).size.height;
    if (visible) {
      _dwell ??= Timer(const Duration(seconds: 2), _autoMarkRead);
    } else {
      _dwell?.cancel();
      _dwell = null;
    }
  }

  Future<void> _autoMarkRead() async {
    _dwell = null;
    if (!mounted || _readSent) return;
    _readSent = true;
    try {
      await SessionScope.of(context).api.post(
        '/courses/${widget.courseId}/chapters/${widget.chapterId}/read',
      );
      // Pas de rechargement : les réponses en cours à l'interrogation sont conservées.
      if (mounted) setState(() => _readNow = true);
    } on ApiException {
      _readSent =
          false; // nouvel essai au prochain passage sur la fin du chapitre
    }
  }

  Future<void> _load() async {
    setState(() {
      loading = true;
      error = null;
    });
    try {
      final json = await SessionScope.of(context).api
          .get('/courses/${widget.courseId}/chapters/${widget.chapterId}');
      setState(() {
        chapter = ChapterDetail.fromJson(json);
        // Les questions changent à chaque tentative : on repart d'un formulaire vide.
        answers.clear();
      });
      // Chapitre court, entièrement visible dès l'ouverture : la lecture compte aussi.
      WidgetsBinding.instance.addPostFrameCallback((_) => _checkContentEnd());
    } on ApiException catch (e) {
      setState(() => error = e.message);
    } finally {
      if (mounted) {
        setState(() => loading = false);
      }
    }
  }

  Future<void> _submitQuiz() async {
    final quiz = chapter?.quiz;
    if (quiz == null) {
      return;
    }
    setState(() => saving = true);
    try {
      final json = await SessionScope.of(context).api.post(
        '/courses/${widget.courseId}/chapters/${widget.chapterId}/quizzes/${quiz.id}',
        {
          'answers': {
            for (final question in quiz.questions)
              '${question.id}': answers[question.id],
          },
          if (quiz.series != null) 'series': quiz.series,
        },
      );
      if (!mounted) {
        return;
      }
      await Navigator.of(context).push(
        MaterialPageRoute(
          builder: (_) => QuizResultScreen(
            courseId: widget.courseId,
            chapterId: widget.chapterId,
            payload: json,
          ),
        ),
      );
      await _load();
    } on ApiException catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(e.message)));
        // 409 : questionnaire déjà soumis → on charge la nouvelle série de questions.
        if (e.statusCode == 409) {
          answers.clear();
          await _load();
        }
      }
    } finally {
      if (mounted) {
        setState(() => saving = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final item = chapter;
    return Scaffold(
      appBar: AppBar(title: Text(item?.title ?? 'Chapitre')),
      body: loading
          ? const Center(child: CircularProgressIndicator())
          : error != null
          ? Center(child: Text(error!))
          : ListView(
              controller: _scroll,
              // Colonne de lecture centrée (tablette, grand écran).
              padding: readingPadding(context, top: 16),
              children: [
                Text(
                  item!.courseTitle,
                  style: const TextStyle(color: Color(0xFF64748B)),
                ),
                const SizedBox(height: 12),
                // Contenu mis en forme (titres, listes, tableaux, images…) avec son sommaire.
                CourseHtml(
                  html: item.contentHtml ?? item.content,
                  sections: item.sections,
                  baseUrl: Uri.parse(SessionScope.of(context).api.baseUrl),
                ),
                // Repère de fin de contenu : la lecture s'enregistre quand il reste visible 2 s.
                SizedBox(key: _contentEnd, height: 1),
                const SizedBox(height: 16),
                if (!item.isFinal)
                  Text(
                    item.read || _readNow ? '✓ Chapitre lu' : 'La lecture s’enregistre automatiquement à la fin du chapitre.',
                    style: TextStyle(
                      color: item.read || _readNow
                          ? const Color(0xFF047857)
                          : const Color(0xFF64748B),
                      fontWeight: item.read || _readNow
                          ? FontWeight.w600
                          : FontWeight.normal,
                    ),
                  ),
                if (item.quiz != null) ...[
                  const SizedBox(height: 28),
                  Text(
                    item.quiz!.title,
                    style: Theme.of(context).textTheme.titleLarge,
                  ),
                  if (item.quiz!.description != null)
                    Text(item.quiz!.description!),
                  Text(
                    'Seuil de réussite : ${item.quiz!.passingScore} %',
                    style: const TextStyle(color: Color(0xFF64748B)),
                  ),
                  const SizedBox(height: 12),
                  for (final question in item.quiz!.questions) ...[
                    const SizedBox(height: 12),
                    Text(
                      question.prompt,
                      style: const TextStyle(fontWeight: FontWeight.w600),
                    ),
                    if (question.imageUrl != null)
                      Padding(
                        padding: const EdgeInsets.only(top: 8),
                        child: ClipRRect(
                          borderRadius: BorderRadius.circular(8),
                          child: Image.network(
                            question.imageUrl!,
                            fit: BoxFit.contain,
                            errorBuilder: (context, error, stackTrace) =>
                                const Text(
                                  'Image indisponible',
                                  style: TextStyle(color: Color(0xFF64748B)),
                                ),
                          ),
                        ),
                      ),
                    if (question.isMultipleChoice)
                      for (final option in question.answers)
                        RadioListTile<int>(
                          title: Text(option.label),
                          value: option.id,
                          groupValue: answers[question.id] as int?,
                          onChanged: (value) =>
                              setState(() => answers[question.id] = value),
                        )
                    else
                      TextField(
                        decoration: const InputDecoration(
                          hintText: 'Votre réponse',
                        ),
                        onChanged: (value) => answers[question.id] = value,
                      ),
                  ],
                  const SizedBox(height: 16),
                  FilledButton(
                    onPressed: saving ? null : _submitQuiz,
                    child: const Text('Soumettre l’interrogation'),
                  ),
                ],
                if (item.nextChapter != null) ...[
                  const SizedBox(height: 16),
                  OutlinedButton(
                    onPressed: () {
                      Navigator.of(context).pushReplacement(
                        MaterialPageRoute(
                          builder: (_) => ChapterScreen(
                            courseId: widget.courseId,
                            chapterId: item.nextChapter!.id,
                          ),
                        ),
                      );
                    },
                    child: Text(
                      'Chapitre suivant : ${item.nextChapter!.title}',
                    ),
                  ),
                ],
              ],
            ),
    );
  }
}
