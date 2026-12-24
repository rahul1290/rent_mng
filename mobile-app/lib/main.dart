import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'core/theme/app_theme.dart';
import 'providers/auth_provider.dart';
import 'screens/home_shell.dart';
import 'screens/login_screen.dart';

void main() {
  runApp(const ProviderScope(child: RentalManagerApp()));
}

class RentalManagerApp extends ConsumerWidget {
  const RentalManagerApp({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final auth = ref.watch(authProvider);

    return MaterialApp(
      title: 'Rental Manager',
      debugShowCheckedModeBanner: false,
      theme: AppTheme.lightTheme(),
      home: auth.isLoading
          ? const Scaffold(body: Center(child: CircularProgressIndicator()))
          : (auth.isAuthenticated ? const HomeShell() : const LoginScreen()),
    );
  }
}
