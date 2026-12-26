import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../providers/auth_provider.dart';
import 'meter_readings_screen.dart';
import 'monthly_bills_screen.dart';
import 'properties_screen.dart';
import 'tenancy_actions_screen.dart';

class MoreScreen extends ConsumerWidget {
  const MoreScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(authProvider).user;

    return Scaffold(
      appBar: AppBar(title: const Text('More', style: TextStyle(fontWeight: FontWeight.bold))),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Card(
            child: ListTile(
              leading: const CircleAvatar(
                backgroundColor: AppTheme.primaryIndigo,
                child: Icon(Icons.person, color: Colors.white),
              ),
              title: Text(user?['name']?.toString() ?? 'Owner', style: const TextStyle(fontWeight: FontWeight.bold)),
              subtitle: Text('${user?['email'] ?? ''} • ${user?['mobile'] ?? ''}'),
            ),
          ),
          const SizedBox(height: 12),
          _MenuTile(icon: Icons.business, title: 'Properties & Monthly Rates', onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const PropertiesScreen()))),
          _MenuTile(icon: Icons.swap_horiz, title: 'Tenancies (Assign / Move-Out / Edit)', onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const TenanciesScreen()))),
          _MenuTile(icon: Icons.login, title: 'Move-In (Assign Room)', onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const MoveInScreen()))),
          _MenuTile(icon: Icons.logout, title: 'Move-Out Tenant', onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const MoveOutScreen()))),
          _MenuTile(icon: Icons.speed, title: 'Meter Readings & History', onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const MeterReadingEntryScreen()))),
          _MenuTile(icon: Icons.receipt_long, title: 'Monthly Bills', onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const MonthlyBillsScreen()))),
          _MenuTile(icon: Icons.account_balance_wallet, title: 'Advance Management', onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const AdvanceManagementScreen()))),
          _MenuTile(icon: Icons.bar_chart, title: 'Financial Reports', onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const ReportsScreen()))),
          _MenuTile(icon: Icons.bolt, title: 'Electricity Rates', onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const ElectricityRatesScreen()))),
          const SizedBox(height: 16),
          OutlinedButton.icon(
            onPressed: () => ref.read(authProvider.notifier).logout(),
            icon: const Icon(Icons.power_settings_new, color: AppTheme.pendingRed),
            label: const Text('Sign Out', style: TextStyle(color: AppTheme.pendingRed)),
          ),
        ],
      ),
    );
  }
}

class _MenuTile extends StatelessWidget {
  final IconData icon;
  final String title;
  final VoidCallback onTap;

  const _MenuTile({required this.icon, required this.title, required this.onTap});

  @override
  Widget build(BuildContext context) {
    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: ListTile(
        leading: Icon(icon, color: AppTheme.primaryIndigo),
        title: Text(title, style: const TextStyle(fontWeight: FontWeight.w500)),
        trailing: const Icon(Icons.chevron_right),
        onTap: onTap,
      ),
    );
  }
}

class AdvanceManagementScreen extends ConsumerStatefulWidget {
  const AdvanceManagementScreen({super.key});

  @override
  ConsumerState<AdvanceManagementScreen> createState() => _AdvanceManagementScreenState();
}

class _AdvanceManagementScreenState extends ConsumerState<AdvanceManagementScreen> {
  Map<String, dynamic>? _data;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    final res = await ref.read(apiClientProvider).get('/advances');
    if (mounted) {
      setState(() {
        _data = Map<String, dynamic>.from(res as Map);
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final tenants = _data?['tenants'] as List? ?? [];
    return Scaffold(
      appBar: AppBar(title: const Text('Advance Balances')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(16),
              children: [
                Card(
                  color: const Color(0xFFEEF2FF),
                  child: ListTile(
                    title: const Text('Total Advance Held'),
                    trailing: Text(
                      Formatters.currency(_data?['total_advance_balance']),
                      style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold, color: AppTheme.primaryIndigo),
                    ),
                  ),
                ),
                const SizedBox(height: 12),
                ...tenants.map((t) {
                  final item = Map<String, dynamic>.from(t as Map);
                  return Card(
                    child: ListTile(
                      title: Text(item['full_name'].toString()),
                      subtitle: Text(item['current_room'] != null ? 'Room ${item['current_room']}' : 'Moved Out'),
                      trailing: Text(Formatters.currency(item['advance_balance']), style: const TextStyle(fontWeight: FontWeight.bold)),
                    ),
                  );
                }),
              ],
            ),
    );
  }
}

class ReportsScreen extends ConsumerStatefulWidget {
  const ReportsScreen({super.key});

  @override
  ConsumerState<ReportsScreen> createState() => _ReportsScreenState();
}

class _ReportsScreenState extends ConsumerState<ReportsScreen> {
  Map<String, dynamic>? _monthly;
  Map<String, dynamic>? _pending;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    final now = DateTime.now();
    Future.wait([
      ref.read(apiClientProvider).get('/reports/monthly', query: {'month': now.month, 'year': now.year}),
      ref.read(apiClientProvider).get('/reports/pending'),
    ]).then((vals) {
      if (!mounted) return;
      setState(() {
        _monthly = Map<String, dynamic>.from(vals[0] as Map);
        _pending = Map<String, dynamic>.from(vals[1] as Map);
        _loading = false;
      });
    });
  }

  @override
  Widget build(BuildContext context) {
    final summary = _monthly?['summary'] as Map<String, dynamic>? ?? {};
    final pendingItems = _pending?['items'] as List? ?? [];

    return Scaffold(
      appBar: AppBar(title: const Text('Reports')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(16),
              children: [
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(16),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text('Monthly Summary (${_monthly?['period'] ?? ''})', style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
                        const SizedBox(height: 10),
                        Text('Rent Collected: ${Formatters.currency(summary['rent_collected'])}'),
                        Text('Electricity Collected: ${Formatters.currency(summary['electricity_collected'])}'),
                        Text('Total Cash Received: ${Formatters.currency(summary['total_cash_received'])}'),
                        Text('Total Pending Dues: ${Formatters.currency(_pending?['total_pending'])}', style: const TextStyle(color: AppTheme.pendingRed, fontWeight: FontWeight.bold)),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 14),
                const Text('Pending Dues Breakdown', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                const SizedBox(height: 8),
                ...pendingItems.map((b) {
                  final item = Map<String, dynamic>.from(b as Map);
                  return Card(
                    child: ListTile(
                      title: Text('Room ${item['room']?['room_number']} – ${item['tenant']?['full_name']}'),
                      subtitle: Text('${item['billing_month']}/${item['billing_year']} • ${item['bill_number']}'),
                      trailing: Text(Formatters.currency(item['remaining_balance']), style: const TextStyle(color: AppTheme.pendingRed, fontWeight: FontWeight.bold)),
                    ),
                  );
                }),
              ],
            ),
    );
  }
}

class ElectricityRatesScreen extends ConsumerStatefulWidget {
  const ElectricityRatesScreen({super.key});

  @override
  ConsumerState<ElectricityRatesScreen> createState() => _ElectricityRatesScreenState();
}

class _ElectricityRatesScreenState extends ConsumerState<ElectricityRatesScreen> {
  List<Map<String, dynamic>> _rates = [];
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    final data = await ref.read(apiClientProvider).get('/electricity-rates');
    if (!mounted) return;
    setState(() {
      _rates = (data as List).map((e) => Map<String, dynamic>.from(e as Map)).toList();
      _loading = false;
    });
  }

  Future<void> _openRateDialog({Map<String, dynamic>? existing}) async {
    final rateCtrl = TextEditingController(text: existing?['rate_per_unit']?.toString() ?? '8.5');
    final fromCtrl = TextEditingController(
      text: existing != null
          ? Formatters.shortDate(existing['effective_from']?.toString())
          : DateTime.now().toIso8601String().substring(0, 10),
    );
    final toCtrl = TextEditingController(
      text: existing?['effective_to'] != null ? Formatters.shortDate(existing!['effective_to']?.toString()) : '',
    );
    final notesCtrl = TextEditingController(text: existing?['notes']?.toString() ?? '');

    final saved = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(existing != null ? 'Edit Tariff Rate' : 'Add Tariff Rate'),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(controller: rateCtrl, keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Rate / Unit (₹) *')),
              const SizedBox(height: 8),
              TextField(controller: fromCtrl, decoration: const InputDecoration(labelText: 'Effective From (YYYY-MM-DD) *')),
              const SizedBox(height: 8),
              TextField(controller: toCtrl, decoration: const InputDecoration(labelText: 'Effective To (optional)')),
              const SizedBox(height: 8),
              TextField(controller: notesCtrl, decoration: const InputDecoration(labelText: 'Notes')),
            ],
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          FilledButton(
            onPressed: () async {
              final payload = {
                'rate_per_unit': double.parse(rateCtrl.text),
                'effective_from': fromCtrl.text.trim(),
                'effective_to': toCtrl.text.trim().isEmpty ? null : toCtrl.text.trim(),
                'notes': notesCtrl.text.trim().isEmpty ? null : notesCtrl.text.trim(),
              };
              if (existing != null) {
                await ref.read(apiClientProvider).put('/electricity-rates/${existing['id']}', data: payload);
              } else {
                await ref.read(apiClientProvider).post('/electricity-rates', data: payload);
              }
              if (ctx.mounted) Navigator.pop(ctx, true);
            },
            child: const Text('Save'),
          ),
        ],
      ),
    );
    if (saved == true) await _load();
  }

  Future<void> _deleteRate(int id) async {
    await ref.read(apiClientProvider).delete('/electricity-rates/$id');
    await _load();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Electricity Tariffs')),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => _openRateDialog(),
        backgroundColor: AppTheme.primaryIndigo,
        foregroundColor: Colors.white,
        icon: const Icon(Icons.add),
        label: const Text('Add Rate'),
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView.builder(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 80),
              itemCount: _rates.length,
              itemBuilder: (_, i) {
                final r = _rates[i];
                final scope = r['room']?['room_number'] != null
                    ? 'Room ${r['room']['room_number']}'
                    : (r['property']?['name'] ?? 'All Rooms');
                return Card(
                  child: ListTile(
                    title: Text('${Formatters.currency(r['rate_per_unit'])} / unit ($scope)', style: const TextStyle(fontWeight: FontWeight.bold)),
                    subtitle: Text('Effective from ${Formatters.shortDate(r['effective_from']?.toString())}'),
                    trailing: Row(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        IconButton(
                          tooltip: 'Edit Rate',
                          icon: const Icon(Icons.edit_outlined, size: 20, color: AppTheme.primaryIndigo),
                          onPressed: () => _openRateDialog(existing: r),
                        ),
                        IconButton(
                          tooltip: 'Delete Rate',
                          icon: const Icon(Icons.delete_outline, size: 20, color: AppTheme.pendingRed),
                          onPressed: () => _deleteRate(r['id'] as int),
                        ),
                      ],
                    ),
                  ),
                );
              },
            ),
    );
  }
}
