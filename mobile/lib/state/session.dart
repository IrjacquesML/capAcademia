import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../api/api_client.dart';
import '../models/billing.dart';
import '../models/models.dart';

class SessionScope extends InheritedNotifier<SessionController> {
  const SessionScope({
    super.key,
    required SessionController controller,
    required super.child,
  }) : super(notifier: controller);

  static SessionController of(BuildContext context) {
    final scope = context.dependOnInheritedWidgetOfExactType<SessionScope>();
    assert(scope != null, 'SessionScope introuvable');
    return scope!.notifier!;
  }
}

class SessionController extends ChangeNotifier {
  SessionController({ApiClient? api}) : api = api ?? ApiClient() {
    this.api.onPaymentRequired = refreshFees;
  }

  final ApiClient api;
  UserAccount? user;
  bool ready = false;
  String? error;

  /// Identité et pied de page définis par le super administrateur (valeurs par défaut hors ligne).
  PlatformInfo platform = const PlatformInfo();

  /// Situation des frais de maintenance (null tant qu'elle n'est pas chargée).
  FeeStatus? fees;

  Future<void> loadPlatform() async {
    try {
      platform = PlatformInfo.fromJson(await api.get('/settings'));
      notifyListeners();
    } catch (_) {
      // Hors ligne : identité par défaut.
    }
  }

  Future<void> refreshFees() async {
    if (user == null) return;
    try {
      fees = FeeStatus.fromJson(await api.get('/payments'));
      notifyListeners();
    } catch (_) {
      // Réseau indisponible : on garde le dernier statut connu.
    }
  }

  /// Déclaration d'un paiement Mobile Money ; renvoie le message du serveur.
  Future<String> declarePayment({
    required String operator,
    required String payerPhone,
    required String reference,
  }) async {
    final json = await api.post('/payments', {
      'operator': operator,
      'payer_phone': payerPhone,
      'reference': reference,
    });
    fees = FeeStatus.fromJson(json);
    notifyListeners();
    return json['message']?.toString() ?? 'Paiement enregistré.';
  }

  /// Suppression définitive du compte (mot de passe demandé), puis déconnexion locale.
  Future<void> deleteAccount(String password) async {
    await api.post('/account/delete', {'password': password});
    await _clearLocal();
  }

  Future<void> restore() async {
    unawaited(loadPlatform());
    final prefs = await SharedPreferences.getInstance();
    final token = prefs.getString('token');
    if (token == null || token.isEmpty) {
      ready = true;
      notifyListeners();
      return;
    }
    api.token = token;
    try {
      final json = await api.get('/me');
      user = UserAccount.fromJson(json['user'] as Map<String, dynamic>);
      unawaited(refreshFees());
    } on ApiException {
      await logout();
    } finally {
      ready = true;
      notifyListeners();
    }
  }

  Future<void> login(String email, String password) async {
    error = null;
    notifyListeners();
    try {
      final json = await api.post('/login', {
        'email': email,
        'password': password,
      });
      api.token = json['token']?.toString();
      user = UserAccount.fromJson(json['user'] as Map<String, dynamic>);
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString('token', api.token ?? '');
      unawaited(refreshFees());
    } on ApiException catch (e) {
      error = e.message;
      rethrow;
    } finally {
      notifyListeners();
    }
  }

  Future<void> logout() async {
    try {
      if (api.token != null) {
        await api.post('/logout');
      }
    } catch (_) {
      // Déconnexion locale même si le réseau échoue.
    }
    await _clearLocal();
  }

  Future<void> _clearLocal() async {
    api.token = null;
    user = null;
    fees = null;
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove('token');
    notifyListeners();
  }
}
