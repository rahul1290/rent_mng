import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:rental_manager_app/core/network/api_client.dart';
import 'package:rental_manager_app/core/utils/formatters.dart';
import 'package:rental_manager_app/providers/auth_provider.dart';
import 'package:rental_manager_app/screens/login_screen.dart';
import 'package:rental_manager_app/screens/meter_readings_screen.dart';
import 'package:rental_manager_app/screens/properties_screen.dart';
import 'package:rental_manager_app/screens/rooms_screen.dart';
import 'package:rental_manager_app/screens/tenants_screen.dart';
import 'package:rental_manager_app/widgets/status_badge.dart';

class _FakeApiClient extends ApiClient {
  @override
  Future<dynamic> get(String path, {Map<String, dynamic>? query}) async {
    if (path == '/rooms') {
      return [
        {
          'id': '1',
          'property_id': '1',
          'room_number': '101',
          'floor_number': '1',
          'monthly_rent': 5000,
          'default_electricity_rate': 8,
          'status': 'vacant',
          'active_meter': {
            'meter_number': 'MTR-101',
            'initial_reading': 100,
          },
        }
      ];
    }
    if (path == '/properties') {
      return [
        {
          'id': 1,
          'name': 'Shanti Niwas',
          'city': 'Delhi',
          'default_electricity_rate': 8,
          'rooms_count': 2,
          'electricity_rates': [
            {
              'id': 10,
              'billing_month': 12,
              'billing_year': 2026,
              'rate_per_unit': 8.5,
              'effective_from': '2026-12-01',
            }
          ],
        }
      ];
    }
    if (path == '/meters') {
      return [
        {
          'id': 1,
          'meter_number': 'MTR-101',
          'status': 'active',
          'room': {'room_number': '101'},
        }
      ];
    }
    if (path == '/meters/missing-readings') {
      return [];
    }
    if (path.endsWith('/readings')) {
      return {
        'meter': {
          'id': 1,
          'meter_number': 'MTR-101',
          'room': {'room_number': '101'},
        },
        'suggested_previous_reading': 1250,
        'applicable_rate': 8,
        'readings': [
          {
            'id': 50,
            'billing_month': 1,
            'billing_year': 2026,
            'reading_date': '2026-01-31',
            'previous_reading': 1150,
            'current_reading': 1250,
            'units_consumed': 100,
            'rate_per_unit': 8,
            'total_amount': 800,
            'maintenance_amount': 0,
            'has_paid_bill': false,
          }
        ],
      };
    }
    return [];
  }
}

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

  testWidgets('MeterReadingEntryScreen renders Month, Year, and Reading Date fields', (WidgetTester tester) async {
    FlutterSecureStorage.setMockInitialValues({});

    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          apiClientProvider.overrideWithValue(_FakeApiClient()),
        ],
        child: const MaterialApp(home: MeterReadingEntryScreen()),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Month *'), findsOneWidget);
    expect(find.text('Year *'), findsOneWidget);
    expect(find.text('Reading Date *'), findsOneWidget);
    expect(find.text('Previous: 1250'), findsOneWidget);
    expect(find.text('Previous Reading *'), findsOneWidget);
    expect(find.text('Rate / Unit (₹) *'), findsOneWidget);
    expect(find.text('Maintenance (₹)'), findsOneWidget);
    await tester.drag(find.byType(ListView), const Offset(0, -500));
    await tester.pumpAndSettle();
    expect(find.byTooltip('Edit Reading'), findsOneWidget);
  });

  testWidgets('PropertiesScreen renders property list and Set Monthly Rate button', (WidgetTester tester) async {
    FlutterSecureStorage.setMockInitialValues({});

    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          apiClientProvider.overrideWithValue(_FakeApiClient()),
        ],
        child: const MaterialApp(home: PropertiesScreen()),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Properties & Rates'), findsOneWidget);
    expect(find.text('Shanti Niwas'), findsOneWidget);
    expect(find.text('Set Month-wise Electricity Rate'), findsOneWidget);
  });

  testWidgets('RoomsScreen opens Edit Room page safely even with stringified IDs', (WidgetTester tester) async {
    FlutterSecureStorage.setMockInitialValues({});

    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          apiClientProvider.overrideWithValue(_FakeApiClient()),
        ],
        child: const MaterialApp(home: RoomsScreen()),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Room 101'), findsOneWidget);
    await tester.tap(find.byTooltip('Edit Room'));
    await tester.pumpAndSettle();

    expect(find.text('Edit Room'), findsOneWidget);
    expect(find.text('101'), findsOneWidget);
    expect(find.text('MTR-101'), findsOneWidget);
    await tester.drag(find.byType(ListView), const Offset(0, -500));
    await tester.pumpAndSettle();
    expect(find.text('Update Room'), findsOneWidget);
  });

  testWidgets('AddTenantScreen pre-fills existing tenant in edit mode', (WidgetTester tester) async {
    FlutterSecureStorage.setMockInitialValues({});

    await tester.pumpWidget(
      const ProviderScope(
        child: MaterialApp(
          home: AddTenantScreen(
            tenant: {
              'id': 1,
              'full_name': 'Pankaj Kumar',
              'mobile': '9811112222',
              'masked_aadhaar': 'XXXX-XXXX-2345',
            },
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Edit Tenant'), findsOneWidget);
    expect(find.text('Pankaj Kumar'), findsOneWidget);
    await tester.drag(find.byType(ListView), const Offset(0, -500));
    await tester.pumpAndSettle();
    expect(find.text('Update Tenant'), findsOneWidget);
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
