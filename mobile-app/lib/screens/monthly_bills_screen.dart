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
      await ref.read(apiClientProvider).post('/bills/generate', data: {
        'month': _month,
        'year': _year,
        'finalize': true,
        'auto_apply_advance': true,
      });
      await _load();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Monthly bills generated!')));
      }
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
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
                    return Card(
                      margin: const EdgeInsets.only(bottom: 10),
                      child: ListTile(
                        title: Text('Room ${b['room']?['room_number']} • ${b['tenant']?['full_name']}', style: const TextStyle(fontWeight: FontWeight.bold)),
                        subtitle: Text(
                          'Rent ${Formatters.currency(b['rent_amount'])} + Elec ${Formatters.currency(b['electricity_amount'])} | Due ${Formatters.currency(b['remaining_balance'])}',
                        ),
                        trailing: Row(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            StatusBadge(status: b['status'].toString()),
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
