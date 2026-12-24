import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rental_manager_app/core/utils/formatters.dart';
import 'package:rental_manager_app/screens/login_screen.dart';
import 'package:rental_manager_app/widgets/status_badge.dart';

void main() {
  testWidgets('Login screen renders credentials form and Sign In button', (WidgetTester tester) async {
    FlutterSecureStorage.setMockInitialValues({});

    await tester.pumpWidget(
      const ProviderScope(
        child: MaterialApp(home: LoginScreen()),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Rental Manager'), findsOneWidget);
    expect(find.text('Sign In'), findsOneWidget);
  });

  testWidgets('StatusBadge renders human-readable labels', (WidgetTester tester) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: Column(
            children: [
              StatusBadge(status: 'paid'),
              StatusBadge(status: 'partially_paid'),
              StatusBadge(status: 'pending'),
              StatusBadge(status: 'vacant'),
            ],
          ),
        ),
      ),
    );

    expect(find.text('Paid'), findsOneWidget);
    expect(find.text('Partial'), findsOneWidget);
    expect(find.text('Pending'), findsOneWidget);
    expect(find.text('Vacant'), findsOneWidget);
  });

  test('Formatters formats INR currency and short dates', () {
    expect(Formatters.currency(5000), '₹5,000');
    expect(Formatters.shortDate('2026-01-31T00:00:00Z'), '2026-01-31');
  });
}
