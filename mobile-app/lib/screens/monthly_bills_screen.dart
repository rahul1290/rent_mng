import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:url_launcher/url_launcher.dart';
import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../providers/auth_provider.dart';
import '../widgets/status_badge.dart';

class MonthlyBillsScreen extends ConsumerStatefulWidget {
  const MonthlyBillsScreen({super.key});

  @override
  ConsumerState<MonthlyBillsScreen> createState() => _MonthlyBillsScreenState();
}

class _MonthlyBillsScreenState extends ConsumerState<MonthlyBillsScreen> {
  late int _month;
  late int _year;
  List<Map<String, dynamic>> _bills = [];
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
      final data = await ref.read(apiClientProvider).get('/bills', query: {'month': _month, 'year': _year});
      if (!mounted) return;
      setState(() {
        _bills = (data as List).map((e) => Map<String, dynamic>.from(e as Map)).toList();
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

  Future<void> _generateAll() async {
    setState(() => _error = null);
    try {
      final res = await ref.read(apiClientProvider).post('/bills/generate', data: {
        'month': _month,
        'year': _year,
        'finalize': true,
        'auto_apply_advance': true,
      });
      final count = (res is List) ? res.length : 0;
      await _load();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Generated $count new monthly bill(s)!')),
        );
      }
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    }
  }

  Future<void> _openEditBillDialog(Map<String, dynamic> b) async {
    final rentCtrl = TextEditingController(text: b['rent_amount']?.toString() ?? '0');
    final elecCtrl = TextEditingController(text: b['electricity_amount']?.toString() ?? '0');
    final otherCtrl = TextEditingController(text: b['other_charges']?.toString() ?? '0');
    final prevOutCtrl = TextEditingController(text: b['previous_outstanding']?.toString() ?? '0');
    final notesCtrl = TextEditingController(text: b['notes']?.toString() ?? '');
    String? dialogError;

    final saved = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setDialogState) => AlertDialog(
          title: Text('Edit Bill ${b['bill_number']}'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                if (dialogError != null)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: Text(dialogError!, style: const TextStyle(color: AppTheme.pendingRed, fontSize: 12)),
                  ),
                TextField(controller: rentCtrl, keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Rent (₹) *')),
                const SizedBox(height: 8),
                TextField(controller: elecCtrl, keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Electricity (₹) *')),
                const SizedBox(height: 8),
                TextField(controller: otherCtrl, keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Maint / Other Charges (₹)')),
                const SizedBox(height: 8),
                TextField(controller: prevOutCtrl, keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Previous Outstanding (₹)')),
                const SizedBox(height: 8),
                TextField(controller: notesCtrl, decoration: const InputDecoration(labelText: 'Notes')),
              ],
            ),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
            FilledButton(
              onPressed: () async {
                try {
                  await ref.read(apiClientProvider).put('/bills/${b['id']}', data: {
                    'rent_amount': double.parse(rentCtrl.text),
                    'electricity_amount': double.parse(elecCtrl.text),
                    'other_charges': double.tryParse(otherCtrl.text) ?? 0,
                    'previous_outstanding': double.tryParse(prevOutCtrl.text) ?? 0,
                    'notes': notesCtrl.text.trim().isEmpty ? null : notesCtrl.text.trim(),
                  });
                  if (ctx.mounted) Navigator.pop(ctx, true);
                } catch (e) {
                  setDialogState(() => dialogError = e.toString());
                }
              },
              child: const Text('Save Bill'),
            ),
          ],
        ),
      ),
    );
    if (saved == true) {
      await _load();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Bill updated!')));
      }
    }
  }

  Future<void> _sendReminder(int billId) async {
    final data = await ref.read(apiClientProvider).get('/whatsapp/reminder/$billId') as Map<String, dynamic>;
    await launchUrl(Uri.parse(data['whatsapp_url'].toString()), mode: LaunchMode.externalApplication);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text('Monthly Bills ($_month/$_year)'),
        actions: [
          TextButton.icon(
            onPressed: _generateAll,
            icon: const Icon(Icons.auto_awesome),
            label: const Text('Generate All'),
          ),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(16),
              children: [
                Row(
                  children: [
                    Expanded(
                      child: DropdownButtonFormField<int>(
                        initialValue: _month,
                        decoration: const InputDecoration(labelText: 'Month'),
                        items: List.generate(12, (i) => DropdownMenuItem(value: i + 1, child: Text('Month ${i + 1}'))),
                        onChanged: (v) {
                          if (v != null) {
                            setState(() => _month = v);
                            _load();
                          }
                        },
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: DropdownButtonFormField<int>(
                        initialValue: _year,
                        decoration: const InputDecoration(labelText: 'Year'),
                        items: [2024, 2025, 2026, 2027, 2028]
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
                const SizedBox(height: 12),
                if (_error != null)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 10),
                    child: Text(_error!, style: const TextStyle(color: AppTheme.pendingRed)),
                  ),
                if (_bills.isEmpty)
                  const Padding(
                    padding: EdgeInsets.all(32),
                    child: Center(child: Text('No bills generated for this month yet. Tap Generate All.')),
                  )
                else
                  ..._bills.map((b) {
                    final other = (b['other_charges'] as num?) ?? 0;
                    final paid = (b['total_paid'] as num?) ?? 0;
                    final canEdit = paid <= 0 && b['status'] != 'cancelled';
                    return Card(
                      margin: const EdgeInsets.only(bottom: 10),
                      child: ListTile(
                        title: Text('Room ${b['room']?['room_number']} • ${b['tenant']?['full_name']}', style: const TextStyle(fontWeight: FontWeight.bold)),
                        subtitle: Text(
                          'Rent ${Formatters.currency(b['rent_amount'])} + Elec ${Formatters.currency(b['electricity_amount'])}'
                          '${other > 0 ? ' + Maint ${Formatters.currency(other)}' : ''}\n'
                          'Payable ${Formatters.currency(b['total_payable'])} | Due ${Formatters.currency(b['remaining_balance'])}',
                        ),
                        isThreeLine: true,
                        trailing: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            StatusBadge(status: b['status'].toString()),
                            if (canEdit)
                              IconButton(
                                tooltip: 'Edit Bill',
                                icon: const Icon(Icons.edit_outlined, size: 20, color: AppTheme.primaryIndigo),
                                onPressed: () => _openEditBillDialog(b),
                              ),
                            if (((b['remaining_balance'] as num?) ?? 0) > 0)
                              IconButton(
                                icon: const Icon(Icons.chat_outlined, color: AppTheme.paidGreen),
                                onPressed: () => _sendReminder(b['id'] as int),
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
