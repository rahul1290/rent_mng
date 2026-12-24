import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../core/network/api_client.dart';

final apiClientProvider = Provider<ApiClient>((ref) => ApiClient());

class AuthState {
  final bool isLoading;
  final bool isAuthenticated;
  final Map<String, dynamic>? user;
  final String? error;

  const AuthState({
    this.isLoading = false,
    this.isAuthenticated = false,
    this.user,
    this.error,
  });

  AuthState copyWith({
    bool? isLoading,
    bool? isAuthenticated,
    Map<String, dynamic>? user,
    String? error,
  }) {
    return AuthState(
      isLoading: isLoading ?? this.isLoading,
      isAuthenticated: isAuthenticated ?? this.isAuthenticated,
      user: user ?? this.user,
      error: error,
    );
  }
}

class AuthNotifier extends StateNotifier<AuthState> {
  final ApiClient _api;

  AuthNotifier(this._api) : super(const AuthState(isLoading: true)) {
    restoreSession();
  }

  Future<void> restoreSession() async {
    try {
      final token = await _api.getToken();
      if (token == null || token.isEmpty) {
        state = const AuthState(isLoading: false, isAuthenticated: false);
        return;
      }
      final user = await _api.get('/profile');
      state = AuthState(
        isLoading: false,
        isAuthenticated: true,
        user: Map<String, dynamic>.from(user as Map),
      );
    } catch (_) {
      await _api.clearToken();
      state = const AuthState(isLoading: false, isAuthenticated: false);
    }
  }

  Future<bool> login(String identifier, String password) async {
    state = state.copyWith(isLoading: true, error: null);
    try {
      final data = await _api.post('/login', data: {
        'login': identifier,
        'password': password,
        'device_name': 'flutter-android',
      }) as Map<String, dynamic>;
      await _api.saveToken(data['token'].toString());
      state = AuthState(
        isLoading: false,
        isAuthenticated: true,
        user: Map<String, dynamic>.from(data['user'] as Map),
      );
      return true;
    } catch (e) {
      state = state.copyWith(isLoading: false, error: e.toString());
      return false;
    }
  }

  Future<void> logout() async {
    try {
      await _api.post('/logout');
    } catch (_) {}
    await _api.clearToken();
    state = const AuthState(isLoading: false, isAuthenticated: false);
  }
}

final authProvider = StateNotifierProvider<AuthNotifier, AuthState>((ref) {
  return AuthNotifier(ref.watch(apiClientProvider));
});
