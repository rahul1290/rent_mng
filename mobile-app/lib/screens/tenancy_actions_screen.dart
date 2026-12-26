import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../providers/auth_provider.dart';
import '../widgets/status_badge.dart';

class TenanciesScreen extends ConsumerStatefulWidget {
  const TenanciesScreen({super.key});

  @override
  ConsumerState<TenanciesScreen> createState() => _TenanciesScreenState();
}

class _TenanciesScreenState extends ConsumerState<TenanciesScreen> {
  List<Map<String, dynamic>> _tenancies = [];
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
      final data = await ref.read(apiClientProvider).get('/tenancies');
      if (!mounted) return;
      setState(() {
        _tenancies = (data as List).map((e) => Map<String, dynamic>.from(e as Map)).toList();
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

  Future<void> _openEditDialog(Map<String, dynamic> t) async {
    final moveInCtrl = TextEditingController(text: Formatters.shortDate(t['move_in_date']?.toString()));
    final moveOutCtrl = TextEditingController(text: t['move_out_date'] != null ? Formatters.shortDate(t['move_out_date']?.toString()) : '');
    final rentCtrl = TextEditingController(text: t['monthly_rent']?.toString() ?? '0');
    final depCtrl = TextEditingController(text: t['security_deposit']?.toString() ?? '0');
    final openCtrl = TextEditingController(text: t['opening_meter_reading']?.toString() ?? '0');
    final closeCtrl = TextEditingController(text: t['closing_meter_reading']?.toString() ?? '');
    final remCtrl = TextEditingController(text: t['remarks']?.toString() ?? '');

    final saved = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text('Edit Room ${t['room']?['room_number']} (${t['tenant']?['full_name']})'),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(controller: moveInCtrl, decoration: const InputDecoration(labelText: 'Move-In Date (YYYY-MM-DD) *')),
              const SizedBox(height: 8),
              TextField(controller: moveOutCtrl, decoration: const InputDecoration(labelText: 'Move-Out Date (YYYY-MM-DD)')),
              const SizedBox(height: 8),
              TextField(controller: rentCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Monthly Rent (₹) *')),
              const SizedBox(height: 8),
              TextField(controller: depCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Security Deposit (₹)')),
              const SizedBox(height: 8),
              TextField(controller: openCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Opening Meter Reading')),
              const SizedBox(height: 8),
              TextField(controller: closeCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Closing Meter Reading')),
              const SizedBox(height: 8),
              TextField(controller: remCtrl, decoration: const InputDecoration(labelText: 'Remarks')),
            ],
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          FilledButton(
            onPressed: () async {
              await ref.read(apiClientProvider).put('/tenancies/${t['id']}', data: {
                'move_in_date': moveInCtrl.text.trim(),
                'move_out_date': moveOutCtrl.text.trim().isEmpty ? null : moveOutCtrl.text.trim(),
                'monthly_rent': double.tryParse(rentCtrl.text) ?? t['monthly_rent'],
                'security_deposit': double.tryParse(depCtrl.text) ?? 0,
                'opening_meter_reading': double.tryParse(openCtrl.text),
                'closing_meter_reading': closeCtrl.text.trim().isEmpty ? null : double.tryParse(closeCtrl.text),
                'remarks': remCtrl.text.trim().isEmpty ? null : remCtrl.text.trim(),
              });
              if (ctx.mounted) Navigator.pop(ctx, true);
            },
            child: const Text('Save'),
          ),
        ],
      ),
    );
    if (saved == true) {
      await _load();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Tenancy updated!')));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Tenancies & History')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(16),
              children: [
                if (_error != null) Text(_error!, style: const TextStyle(color: AppTheme.pendingRed)),
                Row(
                  children: [
                    Expanded(
                      child: FilledButton.icon(
                        onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const MoveInScreen())).then((_) => _load()),
                        style: FilledButton.styleFrom(backgroundColor: AppTheme.primaryIndigo),
                        icon: const Icon(Icons.login, size: 18),
                        label: const Text('Move-In'),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: OutlinedButton.icon(
                        onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const MoveOutScreen())).then((_) => _load()),
                        icon: const Icon(Icons.logout, size: 18, color: AppTheme.partialOrange),
                        label: const Text('Move-Out'),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 12),
                ..._tenancies.map((t) {
                  return Card(
                    margin: const EdgeInsets.only(bottom: 10),
                    child: ListTile(
                      title: Text('Room ${t['room']?['room_number']} • ${t['tenant']?['full_name']}', style: const TextStyle(fontWeight: FontWeight.bold)),
                      subtitle: Text(
                        '${Formatters.shortDate(t['move_in_date']?.toString())} → ${t['move_out_date'] != null ? Formatters.shortDate(t['move_out_date']?.toString()) : 'Active'}\n'
                        'Rent ${Formatters.currency(t['monthly_rent'])} • Meter ${t['opening_meter_reading']} → ${t['closing_meter_reading'] ?? '-'}',
                      ),
                      isThreeLine: true,
                      trailing: Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          StatusBadge(status: t['status'].toString()),
                          IconButton(
                            tooltip: 'Edit Tenancy',
                            icon: const Icon(Icons.edit_outlined, size: 20),
                            onPressed: () => _openEditDialog(t),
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

class MoveInScreen extends ConsumerStatefulWidget {
  const MoveInScreen({super.key});

  @override
  ConsumerState<MoveInScreen> createState() => _MoveInScreenState();
}

class _MoveInScreenState extends ConsumerState<MoveInScreen> {
  List<Map<String, dynamic>> _rooms = [];
  List<Map<String, dynamic>> _tenants = [];
  int? _roomId;
  int? _tenantId;
  final _rentCtrl = TextEditingController();
  final _openMeterCtrl = TextEditingController();
  bool _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    Future.wait([
      ref.read(apiClientProvider).get('/rooms'),
      ref.read(apiClientProvider).get('/tenants'),
    ]).then((vals) {
      if (!mounted) return;
      final rList = (vals[0] as List).map((e) => Map<String, dynamic>.from(e as Map)).where((r) => r['status'] == 'vacant').toList();
      final tList = (vals[1] as List).map((e) => Map<String, dynamic>.from(e as Map)).toList();
      setState(() {
        _rooms = rList;
        _tenants = tList;
      });
    });
  }

  Future<void> _submit() async {
    if (_roomId == null || _tenantId == null) return;
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      await ref.read(apiClientProvider).post('/tenancies', data: {
        'room_id': _roomId,
        'tenant_id': _tenantId,
        'move_in_date': DateTime.now().toIso8601String().substring(0, 10),
        'monthly_rent': double.tryParse(_rentCtrl.text),
        'opening_meter_reading': double.tryParse(_openMeterCtrl.text),
      });
      if (mounted) Navigator.pop(context, true);
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Assign Tenant (Move-In)')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          if (_error != null) Text(_error!, style: const TextStyle(color: AppTheme.pendingRed)),
          DropdownButtonFormField<int>(
            initialValue: _roomId,
            decoration: const InputDecoration(labelText: 'Vacant Room *'),
            items: _rooms.map((r) => DropdownMenuItem(value: r['id'] as int, child: Text('Room ${r['room_number']} (${Formatters.currency(r['monthly_rent'])})'))).toList(),
            onChanged: (v) {
              setState(() => _roomId = v);
              final r = _rooms.firstWhere((item) => item['id'] == v);
              _rentCtrl.text = r['monthly_rent'].toString();
            },
          ),
          const SizedBox(height: 12),
          DropdownButtonFormField<int>(
            initialValue: _tenantId,
            decoration: const InputDecoration(labelText: 'Tenant *'),
            items: _tenants.map((t) => DropdownMenuItem(value: t['id'] as int, child: Text('${t['full_name']} (${t['mobile']})'))).toList(),
            onChanged: (v) => setState(() => _tenantId = v),
          ),
          const SizedBox(height: 12),
          TextField(controller: _rentCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Monthly Rent (₹)')),
          const SizedBox(height: 12),
          TextField(controller: _openMeterCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Opening Meter Reading (optional)')),
          const SizedBox(height: 20),
          FilledButton(
            onPressed: _saving ? null : _submit,
            style: FilledButton.styleFrom(backgroundColor: AppTheme.primaryIndigo, padding: const EdgeInsets.symmetric(vertical: 14)),
            child: Text(_saving ? 'Assigning...' : 'Confirm Move-In'),
          ),
        ],
      ),
    );
  }
}

class MoveOutScreen extends ConsumerStatefulWidget {
  const MoveOutScreen({super.key});

  @override
  ConsumerState<MoveOutScreen> createState() => _MoveOutScreenState();
}

class _MoveOutScreenState extends ConsumerState<MoveOutScreen> {
  List<Map<String, dynamic>> _activeTenancies = [];
  int? _tenancyId;
  final _closeMeterCtrl = TextEditingController();
  final _remarksCtrl = TextEditingController();
  bool _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    ref.read(apiClientProvider).get('/tenancies', query: {'status': 'active'}).then((data) {
      if (!mounted) return;
      setState(() {
        _activeTenancies = (data as List).map((e) => Map<String, dynamic>.from(e as Map)).toList();
      });
    });
  }

  Future<void> _submit() async {
    if (_tenancyId == null) return;
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      await ref.read(apiClientProvider).post('/tenancies/$_tenancyId/move-out', data: {
        'move_out_date': DateTime.now().toIso8601String().substring(0, 10),
        'closing_meter_reading': double.tryParse(_closeMeterCtrl.text),
        'remarks': _remarksCtrl.text.trim().isEmpty ? null : _remarksCtrl.text.trim(),
      });
      if (mounted) Navigator.pop(context, true);
    } catch (e) {
      if (mounted) setState(() => _error = e.toString());
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Tenant Move-Out')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          if (_error != null) Text(_error!, style: const TextStyle(color: AppTheme.pendingRed)),
          DropdownButtonFormField<int>(
            initialValue: _tenancyId,
            decoration: const InputDecoration(labelText: 'Active Tenancy *'),
            items: _activeTenancies.map((t) => DropdownMenuItem(value: t['id'] as int, child: Text('Room ${t['room']?['room_number']} – ${t['tenant']?['full_name']}'))).toList(),
            onChanged: (v) => setState(() => _tenancyId = v),
          ),
          const SizedBox(height: 12),
          TextField(controller: _closeMeterCtrl, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Final Closing Meter Reading')),
          const SizedBox(height: 12),
          TextField(controller: _remarksCtrl, decoration: const InputDecoration(labelText: 'Remarks')),
          const SizedBox(height: 20),
          FilledButton(
            onPressed: _saving ? null : _submit,
            style: FilledButton.styleFrom(backgroundColor: AppTheme.partialOrange, padding: const EdgeInsets.symmetric(vertical: 14)),
            child: Text(_saving ? 'Closing...' : 'Complete Move-Out'),
          ),
        ],
      ),
    );
  }
}
