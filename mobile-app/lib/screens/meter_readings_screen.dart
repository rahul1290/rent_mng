import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../providers/auth_provider.dart';

class MeterReadingEntryScreen extends ConsumerStatefulWidget {
  const MeterReadingEntryScreen({super.key});

  @override
  ConsumerState<MeterReadingEntryScreen> createState() => _MeterReadingEntryScreenState();
}

class _MeterReadingEntryScreenState extends ConsumerState<MeterReadingEntryScreen> {
  List<Map<String, dynamic>> _meters = [];
  int? _meterId;
  Map<String, dynamic>? _meterDetail;
  Map<String, dynamic>? _preview;
  final _currCtrl = TextEditingController();
  final _remarksCtrl = TextEditingController();
  bool _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _loadMeters();
  }

  Future<void> _loadMeters() async {
    final data = await ref.read(apiClientProvider).get('/meters');
    if (!mounted) return;
    final list = (data as List).map((e) => Map<String, dynamic>.from(e as Map)).where((m) => m['status'] == 'active').toList();
    setState(() {
      _meters = list;
      if (list.isNotEmpty) {
        _meterId = list.first['id'] as int;
        _loadReadings(_meterId!);
      }
    });
  }

  Future<void> _loadReadings(int meterId) async {
    final data = await ref.read(apiClientProvider).get('/meters/$meterId/readings');
    if (!mounted) return;
    setState(() {
      _meterDetail = Map<String, dynamic>.from(data as Map);
      _preview = null;
      _currCtrl.clear();
    });
  }

  Future<void> _previewReading() async {
    if (_meterId == null || _currCtrl.text.isEmpty) return;
    setState(() => _error = null);
    try {
      final res = await ref.read(apiClientProvider).post('/meters/$_meterId/readings/preview', data: {
        'current_reading': double.parse(_currCtrl.text),
        'reading_date': DateTime.now().toIso8601String().substring(0, 10),
      });
      if (mounted) setState(() => _preview = Map<String, dynamic>.from(res as Map));
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    }
  }

  Future<void> _save() async {
    if (_meterId == null || _currCtrl.text.isEmpty) return;
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      final now = DateTime.now();
      await ref.read(apiClientProvider).post('/meters/$_meterId/readings', data: {
        'reading_date': now.toIso8601String().substring(0, 10),
        'billing_month': now.month,
        'billing_year': now.year,
        'current_reading': double.parse(_currCtrl.text),
        'remarks': _remarksCtrl.text.trim().isEmpty ? null : _remarksCtrl.text.trim(),
      });
      await _loadReadings(_meterId!);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Meter reading saved!')));
      }
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final history = _meterDetail?['readings'] as List? ?? [];

    return Scaffold(
      appBar: AppBar(title: const Text('Meter Readings')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          if (_error != null) Text(_error!, style: const TextStyle(color: AppTheme.pendingRed)),
          DropdownButtonFormField<int>(
            initialValue: _meterId,
            decoration: const InputDecoration(labelText: 'Room / Meter'),
            items: _meters.map((m) {
              return DropdownMenuItem(
                value: m['id'] as int,
                child: Text('Room ${m['room']?['room_number'] ?? '-'} (${m['meter_number']})'),
              );
            }).toList(),
            onChanged: (v) {
              if (v != null) {
                setState(() => _meterId = v);
                _loadReadings(v);
              }
            },
          ),
          const SizedBox(height: 12),
          if (_meterDetail != null)
            Card(
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text('Previous: ${_meterDetail!['suggested_previous_reading']}', style: const TextStyle(fontWeight: FontWeight.w600)),
                    Text('Rate: ${Formatters.currency(_meterDetail!['applicable_rate'])}/u', style: const TextStyle(color: AppTheme.primaryIndigo, fontWeight: FontWeight.bold)),
                  ],
                ),
              ),
            ),
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(
                child: TextField(
                  controller: _currCtrl,
                  keyboardType: TextInputType.number,
                  decoration: const InputDecoration(labelText: 'Current Reading *'),
                ),
              ),
              const SizedBox(width: 8),
              OutlinedButton(onPressed: _previewReading, child: const Text('Preview')),
            ],
          ),
          if (_preview != null) ...[
            const SizedBox(height: 12),
            Card(
              color: const Color(0xFFEEF2FF),
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('Units Consumed: ${_preview!['units_consumed']} kWh', style: const TextStyle(fontWeight: FontWeight.bold)),
                    Text('Total Charge: ${Formatters.currency(_preview!['total_amount'])}', style: const TextStyle(fontWeight: FontWeight.bold, color: AppTheme.primaryIndigo)),
                  ],
                ),
              ),
            ),
          ],
          const SizedBox(height: 12),
          TextField(controller: _remarksCtrl, decoration: const InputDecoration(labelText: 'Remarks')),
          const SizedBox(height: 14),
          FilledButton(
            onPressed: _saving ? null : _save,
            style: FilledButton.styleFrom(backgroundColor: AppTheme.primaryIndigo, padding: const EdgeInsets.symmetric(vertical: 14)),
            child: Text(_saving ? 'Saving...' : 'Save Meter Reading'),
          ),
          const SizedBox(height: 20),
          const Text('Reading History', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
          const SizedBox(height: 8),
          ...history.map((r) {
            final item = Map<String, dynamic>.from(r as Map);
            return Card(
              child: ListTile(
                title: Text('${item['previous_reading']} → ${item['current_reading']} (${item['units_consumed']} u)'),
                subtitle: Text('${Formatters.shortDate(item['reading_date']?.toString())} • ${item['reading_type']}'),
                trailing: Text(Formatters.currency(item['total_amount']), style: const TextStyle(fontWeight: FontWeight.bold)),
              ),
            );
          }),
        ],
      ),
    );
  }
}
