import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../providers/auth_provider.dart';
import '../widgets/stat_tile.dart';
import '../widgets/status_badge.dart';
import 'meter_readings_screen.dart';
import 'monthly_bills_screen.dart';
import 'payments_screen.dart';
import 'rooms_screen.dart';
import 'tenants_screen.dart';

class DashboardScreen extends ConsumerStatefulWidget {
  final ValueChanged<int>? onNavigateTab;

  const DashboardScreen({super.key, this.onNavigateTab});

  @override
  ConsumerState<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends ConsumerState<DashboardScreen> {
  late int _month;
  late int _year;
  Map<String, dynamic>? _summary;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    final now = DateTime.now();
    _month = now.month;
    _year = now.year;
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final api = ref.read(apiClientProvider);
      final data = await api.get('/dashboard', query: {'month': _month, 'year': _year});
      if (!mounted) return;
      setState(() {
        _summary = Map<String, dynamic>.from(data as Map);
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e.toString();
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final prop = _summary?['property_overview'] as Map<String, dynamic>? ?? {};
    final rent = _summary?['rent_overview'] as Map<String, dynamic>? ?? {};
    final elec = _summary?['electricity_overview'] as Map<String, dynamic>? ?? {};
    final fin = _summary?['financial_overview'] as Map<String, dynamic>? ?? {};
    final roomRows = (_summary?['room_wise_status'] as List? ?? []);

    return Scaffold(
      appBar: AppBar(
        title: Row(
          children: [
            ClipRRect(
              borderRadius: BorderRadius.circular(8),
              child: Image.asset(
                'assets/images/logo.png',
                width: 28,
                height: 28,
                fit: BoxFit.cover,
              ),
            ),
            const SizedBox(width: 10),
            const Text('Rental Manager', style: TextStyle(fontWeight: FontWeight.bold)),
          ],
        ),
        actions: [
          IconButton(icon: const Icon(Icons.refresh), onPressed: _load),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            // Month/Year Filter
            Row(
              children: [
                Expanded(
                  child: DropdownButtonFormField<int>(
                    initialValue: _month,
                    decoration: const InputDecoration(labelText: 'Month'),
                    items: List.generate(
                      12,
                      (i) => DropdownMenuItem(value: i + 1, child: Text('Month ${i + 1}')),
                    ),
                    onChanged: (v) {
                      if (v != null) {
                        setState(() => _month = v);
                        _load();
                      }
                    },
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: DropdownButtonFormField<int>(
                    initialValue: _year,
                    decoration: const InputDecoration(labelText: 'Year'),
                    items: [2024, 2025, 2026, 2027]
                        .map((y) => DropdownMenuItem(value: y, child: Text('$y')))
                        .toList(),
                    onChanged: (v) {
                      if (v != null) {
                        setState(() => _year = v);
                        _load();
                      }
                    },
                  ),
                ),
              ],
            ),
            const SizedBox(height: 16),

            // Quick Actions
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                children: [
                  _QuickChip(
                    icon: Icons.currency_rupee,
                    label: 'Rent Pay',
                    onTap: () => Navigator.push(
                      context,
                      MaterialPageRoute(builder: (_) => const RecordPaymentScreen(initialCategory: 'rent')),
                    ).then((_) => _load()),
                  ),
                  _QuickChip(
                    icon: Icons.bolt,
                    label: 'Elec Pay',
                    onTap: () => Navigator.push(
                      context,
                      MaterialPageRoute(builder: (_) => const RecordPaymentScreen(initialCategory: 'electricity')),
                    ).then((_) => _load()),
                  ),
                  _QuickChip(
                    icon: Icons.speed,
                    label: 'Meter Reading',
                    onTap: () => Navigator.push(
                      context,
                      MaterialPageRoute(builder: (_) => const MeterReadingEntryScreen()),
                    ).then((_) => _load()),
                  ),
                  _QuickChip(
                    icon: Icons.receipt_long,
                    label: 'Generate Bills',
                    onTap: () => Navigator.push(
                      context,
                      MaterialPageRoute(builder: (_) => const MonthlyBillsScreen()),
                    ).then((_) => _load()),
                  ),
                  _QuickChip(
                    icon: Icons.add_home,
                    label: 'Add Room',
                    onTap: () => Navigator.push(
                      context,
                      MaterialPageRoute(builder: (_) => const AddRoomScreen()),
                    ).then((_) => _load()),
                  ),
                  _QuickChip(
                    icon: Icons.person_add,
                    label: 'Add Tenant',
                    onTap: () => Navigator.push(
                      context,
                      MaterialPageRoute(builder: (_) => const AddTenantScreen()),
                    ).then((_) => _load()),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 16),

            if (_error != null)
              Card(
                color: const Color(0xFFFEF2F2),
                child: Padding(
                  padding: const EdgeInsets.all(14),
                  child: Text(_error!, style: const TextStyle(color: Color(0xFFB91C1C))),
                ),
              ),

            if (_loading)
              const Padding(
                padding: EdgeInsets.all(32),
                child: Center(child: CircularProgressIndicator()),
              )
            else ...[
              GridView.count(
                crossAxisCount: 2,
                shrinkWrap: true,
                physics: const NeverScrollableScrollPhysics(),
                childAspectRatio: 1.95,
                crossAxisSpacing: 8,
                mainAxisSpacing: 8,
                children: [
                  StatTile(
                    label: 'Rooms (Occ/Tot)',
                    value: '${prop['occupied_rooms'] ?? 0} / ${prop['total_rooms'] ?? 0}',
                    icon: Icons.meeting_room,
                    color: AppTheme.primaryIndigo,
                  ),
                  StatTile(
                    label: 'Monthly Collected',
                    value: Formatters.currency(fin['total_monthly_collection']),
                    icon: Icons.payments,
                    color: AppTheme.paidGreen,
                  ),
                  StatTile(
                    label: 'Rent Collected',
                    value: Formatters.currency(rent['total_rent_collected']),
                    icon: Icons.home,
                    color: AppTheme.primaryPurple,
                  ),
                  StatTile(
                    label: 'Outstanding Dues',
                    value: Formatters.currency(fin['total_outstanding_amount']),
                    icon: Icons.warning_amber,
                    color: AppTheme.pendingRed,
                  ),
                  StatTile(
                    label: 'Elec Units / Amt',
                    value: '${elec['total_units_consumed'] ?? 0} u',
                    icon: Icons.bolt,
                    color: AppTheme.partialOrange,
                  ),
                  StatTile(
                    label: 'Advance Held',
                    value: Formatters.currency(fin['total_tenant_advance_balance']),
                    icon: Icons.account_balance_wallet,
                    color: AppTheme.primaryIndigo,
                  ),
                ],
              ),
              const SizedBox(height: 18),
              const Text(
                'Room-wise Payment Status',
                style: TextStyle(fontSize: 16, fontWeight: FontWeight.bold),
              ),
              const SizedBox(height: 8),
              if (roomRows.isEmpty)
                const EmptyStateView(
                  icon: Icons.meeting_room_outlined,
                  title: 'No rooms yet',
                  subtitle: 'Tap Add Room to set up your first rental unit.',
                )
              else
                ...roomRows.map((row) {
                  final r = Map<String, dynamic>.from(row as Map);
                  return Card(
                    margin: const EdgeInsets.only(bottom: 8),
                    child: ListTile(
                      title: Text(
                        'Room ${r['room_number']} • ${r['tenant_name'] ?? 'Vacant'}',
                        style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14),
                      ),
                      subtitle: Text(
                        'Rent: ${Formatters.currency(r['rent'])}  |  Elec: ${Formatters.currency(r['electricity'])}',
                        style: const TextStyle(fontSize: 12),
                      ),
                      trailing: Column(
                        mainAxisAlignment: MainAxisAlignment.center,
                        crossAxisAlignment: CrossAxisAlignment.end,
                        children: [
                          StatusBadge(status: (r['rent_status'] ?? 'vacant').toString()),
                          const SizedBox(height: 4),
                          Text(
                            'Due ${Formatters.currency(r['remaining_balance'])}',
                            style: const TextStyle(fontSize: 11, fontWeight: FontWeight.bold),
                          ),
                        ],
                      ),
                    ),
                  );
                }),
            ],
          ],
        ),
      ),
    );
  }
}

class _QuickChip extends StatelessWidget {
  final IconData icon;
  final String label;
  final VoidCallback onTap;

  const _QuickChip({required this.icon, required this.label, required this.onTap});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(right: 8),
      child: ActionChip(
        avatar: Icon(icon, size: 16, color: AppTheme.primaryIndigo),
        label: Text(label, style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w600)),
        onPressed: onTap,
        backgroundColor: Colors.white,
        side: const BorderSide(color: Color(0xFFE2E8F0)),
      ),
    );
  }
}
