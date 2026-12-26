import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../providers/auth_provider.dart';

class PropertiesScreen extends ConsumerStatefulWidget {
  const PropertiesScreen({super.key});

  @override
  ConsumerState<PropertiesScreen> createState() => _PropertiesScreenState();
}

class _PropertiesScreenState extends ConsumerState<PropertiesScreen> {
  static const List<String> _months = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December',
  ];

  List<Map<String, dynamic>> _properties = [];
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final data = await ref.read(apiClientProvider).get('/properties');
      if (!mounted) return;
      setState(() {
        _properties = (data as List).map((e) => Map<String, dynamic>.from(e as Map)).toList();
        _loading = false;
      });
    } catch (e) {
      if (mounted) {
        setState(() {
          _error = e.toString();
          _loading = false;
        });
      }
    }
  }

  Future<void> _openPropertyDialog({Map<String, dynamic>? existing}) async {
    final nameCtrl = TextEditingController(text: existing?['name']?.toString() ?? '');
    final rateCtrl = TextEditingController(text: existing?['default_electricity_rate']?.toString() ?? '8');
    final cityCtrl = TextEditingController(text: existing?['city']?.toString() ?? '');

    final saved = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(existing != null ? 'Edit Property' : 'Add Property'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(controller: nameCtrl, decoration: const InputDecoration(labelText: 'Property Name *')),
            const SizedBox(height: 10),
            TextField(controller: cityCtrl, decoration: const InputDecoration(labelText: 'City')),
            const SizedBox(height: 10),
            TextField(
              controller: rateCtrl,
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              decoration: const InputDecoration(labelText: 'Default Rate (₹/unit) *'),
            ),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          FilledButton(
            onPressed: () async {
              if (nameCtrl.text.trim().isEmpty) return;
              final payload = {
                'name': nameCtrl.text.trim(),
                'city': cityCtrl.text.trim().isEmpty ? null : cityCtrl.text.trim(),
                'default_electricity_rate': double.tryParse(rateCtrl.text) ?? 8.0,
              };
              if (existing != null) {
                await ref.read(apiClientProvider).put('/properties/${existing['id']}', data: payload);
              } else {
                await ref.read(apiClientProvider).post('/properties', data: payload);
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

  Future<void> _openMonthlyRateDialog(Map<String, dynamic> prop) async {
    final now = DateTime.now();
    int month = now.month;
    int year = now.year;
    final rateCtrl = TextEditingController(text: prop['default_electricity_rate'].toString());
    final notesCtrl = TextEditingController();
    final existingRates = (prop['electricity_rates'] as List? ?? [])
        .map((e) => Map<String, dynamic>.from(e as Map))
        .toList();

    final saved = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setModalState) => AlertDialog(
          title: Text('Monthly Rates – ${prop['name']}'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text(
                  'Applies to all rooms in this property for the selected month.',
                  style: TextStyle(fontSize: 12, color: Color(0xFF64748B)),
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<int>(
                  initialValue: month,
                  decoration: const InputDecoration(labelText: 'Month'),
                  items: List.generate(
                    12,
                    (i) => DropdownMenuItem(value: i + 1, child: Text(_months[i])),
                  ),
                  onChanged: (v) => setModalState(() => month = v ?? month),
                ),
                const SizedBox(height: 10),
                DropdownButtonFormField<int>(
                  initialValue: year,
                  decoration: const InputDecoration(labelText: 'Year'),
                  items: [2024, 2025, 2026, 2027, 2028]
                      .map((y) => DropdownMenuItem(value: y, child: Text('$y')))
                      .toList(),
                  onChanged: (v) => setModalState(() => year = v ?? year),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: rateCtrl,
                  keyboardType: const TextInputType.numberWithOptions(decimal: true),
                  decoration: const InputDecoration(labelText: 'Rate per Unit (₹) *'),
                ),
                const SizedBox(height: 10),
                TextField(
                  controller: notesCtrl,
                  decoration: const InputDecoration(labelText: 'Notes (optional)'),
                ),
                if (existingRates.isNotEmpty) ...[
                  const SizedBox(height: 14),
                  const Text('Saved Monthly Rates:', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 12)),
                  const SizedBox(height: 6),
                  ...existingRates.take(6).map((r) {
                    final m = r['billing_month'];
                    final y = r['billing_year'];
                    final label = (m != null && y != null)
                        ? '${_months[(m as int) - 1]} $y'
                        : Formatters.shortDate(r['effective_from']?.toString());
                    return Padding(
                      padding: const EdgeInsets.symmetric(vertical: 2),
                      child: Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          Text(label, style: const TextStyle(fontSize: 12)),
                          Text('${Formatters.currency(r['rate_per_unit'])}/u',
                              style: const TextStyle(fontSize: 12, fontWeight: FontWeight.bold, color: AppTheme.primaryIndigo)),
                        ],
                      ),
                    );
                  }),
                ],
              ],
            ),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
            FilledButton(
              onPressed: () async {
                final val = double.tryParse(rateCtrl.text);
                if (val == null) return;
                await ref.read(apiClientProvider).post('/properties/${prop['id']}/monthly-rate', data: {
                  'billing_month': month,
                  'billing_year': year,
                  'rate_per_unit': val,
                  'notes': notesCtrl.text.trim().isEmpty ? null : notesCtrl.text.trim(),
                });
                if (ctx.mounted) Navigator.pop(ctx, true);
              },
              child: const Text('Save Rate'),
            ),
          ],
        ),
      ),
    );
    if (saved == true) {
      await _load();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Property monthly rate saved!')),
        );
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Properties & Rates')),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => _openPropertyDialog(),
        backgroundColor: AppTheme.primaryIndigo,
        foregroundColor: Colors.white,
        icon: const Icon(Icons.add_business),
        label: const Text('Add Property'),
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 80),
              children: [
                if (_error != null)
                  Text(_error!, style: const TextStyle(color: AppTheme.pendingRed)),
                ..._properties.map((p) {
                  return Card(
                    margin: const EdgeInsets.only(bottom: 10),
                    child: Padding(
                      padding: const EdgeInsets.all(14),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            mainAxisAlignment: MainAxisAlignment.spaceBetween,
                            children: [
                              Text(p['name'].toString(), style: const TextStyle(fontSize: 16, fontWeight: FontWeight.bold)),
                              Text(
                                'Default ${Formatters.currency(p['default_electricity_rate'])}/u',
                                style: const TextStyle(color: AppTheme.primaryIndigo, fontWeight: FontWeight.w600, fontSize: 12),
                              ),
                            ],
                          ),
                          const SizedBox(height: 4),
                          Text('Rooms: ${p['rooms_count'] ?? 0} (${p['occupied_rooms_count'] ?? 0} occupied)',
                              style: const TextStyle(fontSize: 12, color: Color(0xFF64748B))),
                          const SizedBox(height: 10),
                          Row(
                            children: [
                              Expanded(
                                child: OutlinedButton.icon(
                                  onPressed: () => _openMonthlyRateDialog(p),
                                  icon: const Icon(Icons.bolt, size: 18, color: AppTheme.partialOrange),
                                  label: const Text('Set Month-wise Electricity Rate'),
                                ),
                              ),
                              const SizedBox(width: 8),
                              IconButton(
                                tooltip: 'Edit Property',
                                onPressed: () => _openPropertyDialog(existing: p),
                                icon: const Icon(Icons.edit_outlined, color: AppTheme.primaryIndigo),
                              ),
                            ],
                          ),
                        ],
                      ),
                    ),
                  );
                }),
              ],
            ),
    );
  }
}
