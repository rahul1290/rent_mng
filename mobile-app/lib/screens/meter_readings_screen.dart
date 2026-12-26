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
  static const List<String> _monthNames = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December',
  ];

  late int _month;
  late int _year;
  late DateTime _readingDate;

  List<Map<String, dynamic>> _meters = [];
  List<Map<String, dynamic>> _missingRooms = [];
  int? _meterId;
  Map<String, dynamic>? _meterDetail;
  Map<String, dynamic>? _preview;
  final _prevCtrl = TextEditingController();
  final _currCtrl = TextEditingController();
  final _rateCtrl = TextEditingController();
  final _maintCtrl = TextEditingController(text: '0');
  final _remarksCtrl = TextEditingController();
  bool _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    final now = DateTime.now();
    _month = now.month;
    _year = now.year;
    _readingDate = now;
    _loadMeters();
  }

  @override
  void dispose() {
    _prevCtrl.dispose();
    _currCtrl.dispose();
    _rateCtrl.dispose();
    _maintCtrl.dispose();
    _remarksCtrl.dispose();
    super.dispose();
  }

  String get _readingDateStr => _readingDate.toIso8601String().substring(0, 10);

  Future<void> _loadMeters() async {
    try {
      final api = ref.read(apiClientProvider);
      final results = await Future.wait([
        api.get('/meters'),
        api.get('/meters/missing-readings', query: {'month': _month, 'year': _year}),
      ]);
      if (!mounted) return;
      final list = (results[0] as List)
          .map((e) => Map<String, dynamic>.from(e as Map))
          .where((m) => m['status'] == 'active')
          .toList();
      final missing = (results[1] as List)
          .map((e) => Map<String, dynamic>.from(e as Map))
          .toList();

      setState(() {
        _meters = list;
        _missingRooms = missing;
        if (list.isNotEmpty && (_meterId == null || !list.any((m) => m['id'] == _meterId))) {
          _meterId = list.first['id'] as int;
        }
      });
      if (_meterId != null) {
        await _loadReadings(_meterId!);
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = e.toString());
      }
    }
  }

  Future<void> _loadMissingReadings() async {
    try {
      final data = await ref.read(apiClientProvider).get(
        '/meters/missing-readings',
        query: {'month': _month, 'year': _year},
      );
      if (!mounted) return;
      setState(() {
        _missingRooms = (data as List)
            .map((e) => Map<String, dynamic>.from(e as Map))
            .toList();
      });
    } catch (_) {}
  }

  Future<void> _loadReadings(int meterId) async {
    try {
      final data = await ref.read(apiClientProvider).get(
        '/meters/$meterId/readings',
        query: {
          'reading_date': _readingDateStr,
          'month': _month,
          'year': _year,
        },
      );
      if (!mounted) return;
      final map = Map<String, dynamic>.from(data as Map);
      setState(() {
        _meterDetail = map;
        _prevCtrl.text = (map['suggested_previous_reading'] ?? '0').toString();
        _rateCtrl.text = (map['applicable_rate'] ?? '').toString();
        _preview = null;
        _currCtrl.clear();
      });
    } catch (e) {
      if (mounted) {
        setState(() => _error = e.toString());
      }
    }
  }

  Future<void> _pickReadingDate() async {
    final picked = await showDatePicker(
      context: context,
      initialDate: _readingDate,
      firstDate: DateTime(2020),
      lastDate: DateTime(2100),
    );
    if (picked != null && mounted) {
      setState(() => _readingDate = picked);
      if (_meterId != null) {
        await _loadReadings(_meterId!);
      }
    }
  }

  Future<void> _previewReading() async {
    if (_meterId == null || _currCtrl.text.isEmpty) return;
    setState(() => _error = null);
    try {
      final res = await ref.read(apiClientProvider).post('/meters/$_meterId/readings/preview', data: {
        'previous_reading': double.tryParse(_prevCtrl.text),
        'current_reading': double.parse(_currCtrl.text),
        'reading_date': _readingDateStr,
        'billing_month': _month,
        'billing_year': _year,
        'rate_per_unit': double.tryParse(_rateCtrl.text),
        'maintenance_amount': double.tryParse(_maintCtrl.text) ?? 0,
      });
      if (mounted) {
        setState(() => _preview = Map<String, dynamic>.from(res as Map));
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = e.toString());
      }
    }
  }

  Future<void> _save() async {
    if (_meterId == null || _currCtrl.text.isEmpty) return;
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      await ref.read(apiClientProvider).post('/meters/$_meterId/readings', data: {
        'reading_date': _readingDateStr,
        'billing_month': _month,
        'billing_year': _year,
        'previous_reading': double.tryParse(_prevCtrl.text),
        'current_reading': double.parse(_currCtrl.text),
        'rate_per_unit': double.tryParse(_rateCtrl.text),
        'maintenance_amount': double.tryParse(_maintCtrl.text) ?? 0,
        'remarks': _remarksCtrl.text.trim().isEmpty ? null : _remarksCtrl.text.trim(),
      });
      _remarksCtrl.clear();
      _maintCtrl.text = '0';
      await _loadReadings(_meterId!);
      await _loadMissingReadings();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Meter reading saved!')),
        );
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = e.toString());
      }
    } finally {
      if (mounted) {
        setState(() => _saving = false);
      }
    }
  }

  Future<void> _openEditReadingDialog(Map<String, dynamic> r) async {
    int editMonth = (r['billing_month'] as num?)?.toInt() ?? _month;
    int editYear = (r['billing_year'] as num?)?.toInt() ?? _year;
    final dateCtrl = TextEditingController(text: Formatters.shortDate(r['reading_date']?.toString()));
    final prevCtrl = TextEditingController(text: r['previous_reading']?.toString() ?? '0');
    final currCtrl = TextEditingController(text: r['current_reading']?.toString() ?? '0');
    final rateCtrl = TextEditingController(text: r['rate_per_unit']?.toString() ?? '8');
    final maintCtrl = TextEditingController(text: (r['maintenance_amount'] ?? 0).toString());
    final remarksCtrl = TextEditingController(text: r['remarks']?.toString() ?? '');
    String? dialogError;

    final saved = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setDialogState) => AlertDialog(
          title: Text('Edit Reading (${r['billing_month']}/${r['billing_year']})'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                if (dialogError != null)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: Text(dialogError!, style: const TextStyle(color: AppTheme.pendingRed, fontSize: 12)),
                  ),
                Row(
                  children: [
                    Expanded(
                      child: DropdownButtonFormField<int>(
                        initialValue: editMonth,
                        decoration: const InputDecoration(labelText: 'Month'),
                        items: List.generate(12, (i) => DropdownMenuItem(value: i + 1, child: Text(_monthNames[i]))),
                        onChanged: (v) => setDialogState(() => editMonth = v ?? editMonth),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: DropdownButtonFormField<int>(
                        initialValue: editYear,
                        decoration: const InputDecoration(labelText: 'Year'),
                        items: [2024, 2025, 2026, 2027, 2028]
                            .map((y) => DropdownMenuItem(value: y, child: Text('$y')))
                            .toList(),
                        onChanged: (v) => setDialogState(() => editYear = v ?? editYear),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                TextField(controller: dateCtrl, decoration: const InputDecoration(labelText: 'Reading Date (YYYY-MM-DD)')),
                const SizedBox(height: 8),
                Row(
                  children: [
                    Expanded(
                      child: TextField(
                        controller: prevCtrl,
                        keyboardType: const TextInputType.numberWithOptions(decimal: true),
                        decoration: const InputDecoration(labelText: 'Previous *'),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: TextField(
                        controller: currCtrl,
                        keyboardType: const TextInputType.numberWithOptions(decimal: true),
                        decoration: const InputDecoration(labelText: 'Current *'),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                Row(
                  children: [
                    Expanded(
                      child: TextField(
                        controller: rateCtrl,
                        keyboardType: const TextInputType.numberWithOptions(decimal: true),
                        decoration: const InputDecoration(labelText: 'Rate / Unit (₹)'),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: TextField(
                        controller: maintCtrl,
                        keyboardType: const TextInputType.numberWithOptions(decimal: true),
                        decoration: const InputDecoration(labelText: 'Maintenance (₹)'),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 8),
                TextField(controller: remarksCtrl, decoration: const InputDecoration(labelText: 'Remarks')),
              ],
            ),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
            FilledButton(
              onPressed: () async {
                try {
                  await ref.read(apiClientProvider).put('/meters/readings/${r['id']}', data: {
                    'reading_date': dateCtrl.text.trim(),
                    'billing_month': editMonth,
                    'billing_year': editYear,
                    'previous_reading': double.parse(prevCtrl.text),
                    'current_reading': double.parse(currCtrl.text),
                    'rate_per_unit': double.parse(rateCtrl.text),
                    'maintenance_amount': double.tryParse(maintCtrl.text) ?? 0,
                    'remarks': remarksCtrl.text.trim().isEmpty ? null : remarksCtrl.text.trim(),
                  });
                  if (ctx.mounted) Navigator.pop(ctx, true);
                } catch (e) {
                  setDialogState(() => dialogError = e.toString());
                }
              },
              child: const Text('Update Reading'),
            ),
          ],
        ),
      ),
    );
    if (saved == true && _meterId != null) {
      await _loadReadings(_meterId!);
      await _loadMissingReadings();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Meter reading updated!')),
        );
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final history = _meterDetail?['readings'] as List? ?? [];
    final tenantName = _meterDetail?['meter']?['room']?['active_tenancy']?['tenant']?['full_name'];

    return Scaffold(
      appBar: AppBar(title: const Text('Meter Readings')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          if (_missingRooms.isNotEmpty) ...[
            Card(
              color: const Color(0xFFFFFBEB),
              child: Padding(
                padding: const EdgeInsets.all(12),
                child: Row(
                  children: [
                    const Icon(Icons.warning_amber_rounded, color: AppTheme.partialOrange),
                    const SizedBox(width: 10),
                    Expanded(
                      child: Text(
                        '${_missingRooms.length} room(s) missing reading for ${_monthNames[_month - 1]} $_year: '
                        '${_missingRooms.map((r) => 'Room ${r['room_number']}').join(', ')}',
                        style: const TextStyle(fontSize: 12, color: Color(0xFF92400E), fontWeight: FontWeight.w500),
                      ),
                    ),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 12),
          ],
          if (_error != null) ...[
            Text(_error!, style: const TextStyle(color: AppTheme.pendingRed)),
            const SizedBox(height: 8),
          ],
          DropdownButtonFormField<int>(
            initialValue: _meterId,
            decoration: const InputDecoration(labelText: 'Room / Meter *'),
            items: _meters.map((m) {
              final tName = m['room']?['active_tenancy']?['tenant']?['full_name'];
              return DropdownMenuItem(
                value: m['id'] as int,
                child: Text(
                  'Room ${m['room']?['room_number'] ?? '-'} (${m['meter_number']})${tName != null ? ' - $tName' : ''}',
                  overflow: TextOverflow.ellipsis,
                ),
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
          Row(
            children: [
              Expanded(
                flex: 3,
                child: DropdownButtonFormField<int>(
                  initialValue: _month,
                  decoration: const InputDecoration(labelText: 'Month *'),
                  items: List.generate(
                    12,
                    (i) => DropdownMenuItem(
                      value: i + 1,
                      child: Text(_monthNames[i]),
                    ),
                  ),
                  onChanged: (v) {
                    if (v != null) {
                      setState(() => _month = v);
                      _loadMissingReadings();
                      if (_meterId != null) _loadReadings(_meterId!);
                    }
                  },
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                flex: 2,
                child: DropdownButtonFormField<int>(
                  initialValue: _year,
                  decoration: const InputDecoration(labelText: 'Year *'),
                  items: [2024, 2025, 2026, 2027, 2028]
                      .map((y) => DropdownMenuItem(value: y, child: Text('$y')))
                      .toList(),
                  onChanged: (v) {
                    if (v != null) {
                      setState(() => _year = v);
                      _loadMissingReadings();
                      if (_meterId != null) _loadReadings(_meterId!);
                    }
                  },
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          InkWell(
            onTap: _pickReadingDate,
            borderRadius: BorderRadius.circular(12),
            child: InputDecorator(
              decoration: const InputDecoration(
                labelText: 'Reading Date *',
                suffixIcon: Icon(Icons.calendar_today_outlined, size: 18),
              ),
              child: Text(_readingDateStr),
            ),
          ),
          const SizedBox(height: 12),
          if (_meterDetail != null)
            Card(
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Column(
                  children: [
                    if (tenantName != null) ...[
                      Row(
                        mainAxisAlignment: MainAxisAlignment.spaceBetween,
                        children: [
                          const Text('Current Tenant', style: TextStyle(fontSize: 12, color: Color(0xFF64748B))),
                          Text(tenantName.toString(), style: const TextStyle(fontWeight: FontWeight.w600)),
                        ],
                      ),
                      const SizedBox(height: 6),
                    ],
                    Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        Text('Previous: ${_meterDetail!['suggested_previous_reading']}', style: const TextStyle(fontWeight: FontWeight.w600)),
                        Text('Property Rate: ${Formatters.currency(_meterDetail!['applicable_rate'])}/u', style: const TextStyle(color: AppTheme.primaryIndigo, fontWeight: FontWeight.bold)),
                      ],
                    ),
                  ],
                ),
              ),
            ),
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(
                child: TextField(
                  controller: _prevCtrl,
                  keyboardType: const TextInputType.numberWithOptions(decimal: true),
                  decoration: const InputDecoration(labelText: 'Previous Reading *'),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: TextField(
                  controller: _currCtrl,
                  keyboardType: const TextInputType.numberWithOptions(decimal: true),
                  decoration: const InputDecoration(labelText: 'Current Reading *'),
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          Align(
            alignment: Alignment.centerRight,
            child: OutlinedButton(onPressed: _previewReading, child: const Text('Preview Charges')),
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(
                child: TextField(
                  controller: _rateCtrl,
                  keyboardType: const TextInputType.numberWithOptions(decimal: true),
                  decoration: const InputDecoration(labelText: 'Rate / Unit (₹) *'),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: TextField(
                  controller: _maintCtrl,
                  keyboardType: const TextInputType.numberWithOptions(decimal: true),
                  decoration: const InputDecoration(labelText: 'Maintenance (₹)'),
                ),
              ),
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
                    Text('Units: ${_preview!['units_consumed']} kWh @ ${Formatters.currency(_preview!['rate_per_unit'])}/u', style: const TextStyle(fontWeight: FontWeight.w600)),
                    Text('Electricity Charge: ${Formatters.currency(_preview!['total_amount'])}'),
                    Text('Maintenance Amount: ${Formatters.currency(_preview!['maintenance_amount'] ?? 0)}'),
                    const Divider(),
                    Text('Total (Elec + Maint): ${Formatters.currency(_preview!['grand_total'] ?? _preview!['total_amount'])}', style: const TextStyle(fontWeight: FontWeight.bold, color: AppTheme.primaryIndigo)),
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
            final maint = (item['maintenance_amount'] as num?) ?? 0;
            final isPaidLocked = item['has_paid_bill'] == true;
            return Card(
              child: ListTile(
                title: Text('${item['previous_reading']} → ${item['current_reading']} (${item['units_consumed']} u @ ${Formatters.currency(item['rate_per_unit'])})'),
                subtitle: Text('${item['billing_month']}/${item['billing_year']} • ${Formatters.shortDate(item['reading_date']?.toString())}${maint > 0 ? ' • Maint ${Formatters.currency(maint)}' : ''}'),
                trailing: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(Formatters.currency(item['total_amount']), style: const TextStyle(fontWeight: FontWeight.bold)),
                    if (!isPaidLocked)
                      IconButton(
                        tooltip: 'Edit Reading',
                        icon: const Icon(Icons.edit_outlined, size: 20, color: AppTheme.primaryIndigo),
                        onPressed: () => _openEditReadingDialog(item),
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
