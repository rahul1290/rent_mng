import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../providers/auth_provider.dart';
import '../widgets/stat_tile.dart';
import '../widgets/status_badge.dart';

int? _toInt(dynamic v) => v is int ? v : int.tryParse(v?.toString() ?? '');

class RoomsScreen extends ConsumerStatefulWidget {
  const RoomsScreen({super.key});

  @override
  ConsumerState<RoomsScreen> createState() => _RoomsScreenState();
}

class _RoomsScreenState extends ConsumerState<RoomsScreen> {
  List<Map<String, dynamic>> _rooms = [];
  String _search = '';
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
      final api = ref.read(apiClientProvider);
      final data = await api.get('/rooms', query: _search.isEmpty ? null : {'search': _search});
      if (!mounted) return;
      setState(() {
        _rooms = (data as List).map((e) => Map<String, dynamic>.from(e as Map)).toList();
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

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Rooms', style: TextStyle(fontWeight: FontWeight.bold))),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const AddRoomScreen())).then((_) => _load()),
        backgroundColor: AppTheme.primaryIndigo,
        foregroundColor: Colors.white,
        icon: const Icon(Icons.add),
        label: const Text('Add Room'),
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 8),
            child: TextField(
              decoration: const InputDecoration(
                hintText: 'Search room or tenant...',
                prefixIcon: Icon(Icons.search),
              ),
              onChanged: (v) {
                _search = v;
                _load();
              },
            ),
          ),
          if (_error != null)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
              child: Text(_error!, style: const TextStyle(color: AppTheme.pendingRed, fontSize: 12)),
            ),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : _rooms.isEmpty
                    ? const EmptyStateView(
                        icon: Icons.meeting_room_outlined,
                        title: 'No rooms found',
                        subtitle: 'Add a room using the + button below.',
                      )
                    : RefreshIndicator(
                        onRefresh: _load,
                        child: ListView.builder(
                          padding: const EdgeInsets.fromLTRB(16, 4, 16, 80),
                          itemCount: _rooms.length,
                          itemBuilder: (_, i) {
                            final r = _rooms[i];
                            final activeTenancy = r['active_tenancy'] is Map ? r['active_tenancy'] as Map : null;
                            final tenant = activeTenancy?['tenant'] is Map ? activeTenancy!['tenant'] as Map : null;
                            final roomId = _toInt(r['id']) ?? 0;
                            return Card(
                              margin: const EdgeInsets.only(bottom: 10),
                              child: InkWell(
                                borderRadius: BorderRadius.circular(12),
                                onTap: () => Navigator.push(
                                  context,
                                  MaterialPageRoute(builder: (_) => RoomDetailScreen(roomId: roomId)),
                                ).then((_) => _load()),
                                child: Padding(
                                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
                                  child: Row(
                                    children: [
                                      Expanded(
                                        child: Column(
                                          crossAxisAlignment: CrossAxisAlignment.start,
                                          children: [
                                            Text(
                                              'Room ${r['room_number']}',
                                              style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15),
                                            ),
                                            const SizedBox(height: 3),
                                            Text(
                                              tenant != null
                                                  ? '${tenant['full_name']} • ${Formatters.currency(r['monthly_rent'])}/mo'
                                                  : 'Vacant • ${Formatters.currency(r['monthly_rent'])}/mo',
                                              style: const TextStyle(fontSize: 13, color: Color(0xFF64748B)),
                                            ),
                                          ],
                                        ),
                                      ),
                                      const SizedBox(width: 8),
                                      StatusBadge(status: (r['status'] ?? 'vacant').toString()),
                                      const SizedBox(width: 4),
                                      IconButton(
                                        tooltip: 'Edit Room',
                                        icon: const Icon(Icons.edit_outlined, size: 20, color: AppTheme.primaryIndigo),
                                        onPressed: () => Navigator.push(
                                          context,
                                          MaterialPageRoute(builder: (_) => AddRoomScreen(room: r)),
                                        ).then((_) => _load()),
                                      ),
                                    ],
                                  ),
                                ),
                              ),
                            );
                          },
                        ),
                      ),
          ),
        ],
      ),
    );
  }
}

class AddRoomScreen extends ConsumerStatefulWidget {
  final Map<String, dynamic>? room;

  const AddRoomScreen({super.key, this.room});

  @override
  ConsumerState<AddRoomScreen> createState() => _AddRoomScreenState();
}

class _AddRoomScreenState extends ConsumerState<AddRoomScreen> {
  final _formKey = GlobalKey<FormState>();
  final _roomNo = TextEditingController();
  final _floor = TextEditingController();
  final _rent = TextEditingController(text: '5000');
  final _rate = TextEditingController(text: '8');
  final _meterNo = TextEditingController();
  final _initialReading = TextEditingController(text: '0');
  final _description = TextEditingController();
  List<Map<String, dynamic>> _properties = [];
  int? _propertyId;
  String _status = 'vacant';
  bool _saving = false;
  String? _error;

  bool get _isEdit => widget.room != null;

  @override
  void initState() {
    super.initState();
    final r = widget.room;
    if (r != null) {
      final meter = r['active_meter'] is Map ? Map<String, dynamic>.from(r['active_meter'] as Map) : null;
      _roomNo.text = r['room_number']?.toString() ?? '';
      _floor.text = r['floor_number']?.toString() ?? '';
      _rent.text = r['monthly_rent']?.toString() ?? '5000';
      _rate.text = r['default_electricity_rate']?.toString() ?? '8';
      _meterNo.text = meter?['meter_number']?.toString() ?? '';
      _initialReading.text = meter?['initial_reading']?.toString() ?? '0';
      _description.text = r['description']?.toString() ?? '';
      _status = (r['status'] ?? 'vacant').toString();
      _propertyId = _toInt(r['property_id']);
    } else {
      ref.read(apiClientProvider).get('/properties').then((data) {
        if (!mounted) return;
        final list = (data as List).map((e) => Map<String, dynamic>.from(e as Map)).toList();
        setState(() {
          _properties = list;
          if (_propertyId == null && list.isNotEmpty) {
            _propertyId = _toInt(list.first['id']);
          }
        });
      }).catchError((e) {
        if (mounted) setState(() => _error = e.toString());
      });
    }
  }

  @override
  void dispose() {
    _roomNo.dispose();
    _floor.dispose();
    _rent.dispose();
    _rate.dispose();
    _meterNo.dispose();
    _initialReading.dispose();
    _description.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    if (!_formKey.currentState!.validate() || (!_isEdit && _propertyId == null)) return;
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      final api = ref.read(apiClientProvider);
      if (_isEdit) {
        final payload = <String, dynamic>{
          'room_number': _roomNo.text.trim(),
          'floor_number': _floor.text.trim().isEmpty ? null : _floor.text.trim(),
          'monthly_rent': double.parse(_rent.text),
          'default_electricity_rate': double.tryParse(_rate.text),
          'meter_number': _meterNo.text.trim().isEmpty ? null : _meterNo.text.trim(),
          'initial_reading': double.tryParse(_initialReading.text),
          'description': _description.text.trim().isEmpty ? null : _description.text.trim(),
        };
        if (_status != 'occupied') {
          payload['status'] = _status;
        }
        await api.put('/rooms/${widget.room!['id']}', data: payload);
      } else {
        await api.post('/rooms', data: {
          'property_id': _propertyId,
          'room_number': _roomNo.text.trim(),
          'floor_number': _floor.text.trim().isEmpty ? null : _floor.text.trim(),
          'monthly_rent': double.parse(_rent.text),
          'default_electricity_rate': double.tryParse(_rate.text),
          'meter_number': _meterNo.text.trim().isEmpty ? null : _meterNo.text.trim(),
          'initial_reading': double.tryParse(_initialReading.text) ?? 0,
          'description': _description.text.trim().isEmpty ? null : _description.text.trim(),
        });
      }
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
      appBar: AppBar(title: Text(_isEdit ? 'Edit Room' : 'Add Room')),
      body: Form(
        key: _formKey,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            if (_error != null)
              Padding(
                padding: const EdgeInsets.only(bottom: 12),
                child: Text(_error!, style: const TextStyle(color: AppTheme.pendingRed)),
              ),
            if (!_isEdit && _properties.isNotEmpty)
              DropdownButtonFormField<int>(
                initialValue: _propertyId,
                decoration: const InputDecoration(labelText: 'Property'),
                items: _properties
                    .map((p) => DropdownMenuItem(value: _toInt(p['id']) ?? 0, child: Text(p['name'].toString())))
                    .toList(),
                onChanged: (v) => setState(() => _propertyId = v),
              ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _roomNo,
              decoration: const InputDecoration(labelText: 'Room Number *'),
              validator: (v) => (v == null || v.isEmpty) ? 'Required' : null,
            ),
            const SizedBox(height: 12),
            TextFormField(controller: _floor, decoration: const InputDecoration(labelText: 'Floor Number')),
            const SizedBox(height: 12),
            TextFormField(
              controller: _rent,
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              decoration: const InputDecoration(labelText: 'Monthly Rent (₹) *'),
              validator: (v) => (v == null || v.isEmpty) ? 'Required' : null,
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _rate,
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              decoration: const InputDecoration(labelText: 'Electricity Rate (₹/unit)'),
            ),
            const SizedBox(height: 12),
            TextFormField(controller: _meterNo, decoration: const InputDecoration(labelText: 'Electricity Meter Number')),
            const SizedBox(height: 12),
            TextFormField(
              controller: _initialReading,
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              decoration: const InputDecoration(labelText: 'Initial Meter Reading'),
            ),
            if (_isEdit && _status != 'occupied') ...[
              const SizedBox(height: 12),
              DropdownButtonFormField<String>(
                initialValue: _status == 'maintenance' ? 'maintenance' : 'vacant',
                decoration: const InputDecoration(labelText: 'Room Status'),
                items: const [
                  DropdownMenuItem(value: 'vacant', child: Text('Vacant')),
                  DropdownMenuItem(value: 'maintenance', child: Text('Maintenance')),
                ],
                onChanged: (v) => setState(() => _status = v ?? _status),
              ),
            ],
            const SizedBox(height: 12),
            TextFormField(
              controller: _description,
              decoration: const InputDecoration(labelText: 'Description / Notes'),
            ),
            const SizedBox(height: 20),
            FilledButton(
              onPressed: _saving ? null : _save,
              style: FilledButton.styleFrom(backgroundColor: AppTheme.primaryIndigo, padding: const EdgeInsets.symmetric(vertical: 14)),
              child: Text(_saving ? 'Saving...' : (_isEdit ? 'Update Room' : 'Save Room')),
            ),
          ],
        ),
      ),
    );
  }
}

class RoomDetailScreen extends ConsumerStatefulWidget {
  final int roomId;
  const RoomDetailScreen({super.key, required this.roomId});

  @override
  ConsumerState<RoomDetailScreen> createState() => _RoomDetailScreenState();
}

class _RoomDetailScreenState extends ConsumerState<RoomDetailScreen> {
  Map<String, dynamic>? _history;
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
      final data = await ref.read(apiClientProvider).get('/rooms/${widget.roomId}/history');
      if (!mounted) return;
      setState(() {
        _history = Map<String, dynamic>.from(data as Map);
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

  @override
  Widget build(BuildContext context) {
    final room = _history?['room'] as Map<String, dynamic>?;
    final tenancies = _history?['tenancies'] as List? ?? [];
    final bills = _history?['bills'] as List? ?? [];

    return Scaffold(
      appBar: AppBar(
        title: Text(room != null ? 'Room ${room['room_number']}' : 'Room Details'),
        actions: [
          if (room != null)
            IconButton(
              tooltip: 'Edit Room',
              icon: const Icon(Icons.edit_outlined),
              onPressed: () => Navigator.push(
                context,
                MaterialPageRoute(builder: (_) => AddRoomScreen(room: room)),
              ).then((_) => _load()),
            ),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? Center(
                  child: Padding(
                    padding: const EdgeInsets.all(24),
                    child: Text(_error!, style: const TextStyle(color: AppTheme.pendingRed)),
                  ),
                )
              : ListView(
              padding: const EdgeInsets.all(16),
              children: [
                Card(
                  child: ListTile(
                    title: Text('Default Rent: ${Formatters.currency(room?['monthly_rent'])}'),
                    subtitle: Text('Floor: ${room?['floor_number'] ?? '-'}'),
                    trailing: StatusBadge(status: (room?['status'] ?? 'vacant').toString()),
                  ),
                ),
                const SizedBox(height: 16),
                const Text('Tenancy History', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                const SizedBox(height: 8),
                ...tenancies.map((t) {
                  final item = Map<String, dynamic>.from(t as Map);
                  return Card(
                    child: ListTile(
                      title: Text(item['tenant']?['full_name']?.toString() ?? '-'),
                      subtitle: Text(
                        '${Formatters.shortDate(item['move_in_date']?.toString())} → ${item['move_out_date'] != null ? Formatters.shortDate(item['move_out_date']?.toString()) : 'Current'}',
                      ),
                      trailing: StatusBadge(status: item['status'].toString()),
                    ),
                  );
                }),
                const SizedBox(height: 16),
                const Text('Monthly Bills', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                const SizedBox(height: 8),
                ...bills.map((b) {
                  final item = Map<String, dynamic>.from(b as Map);
                  return Card(
                    child: ListTile(
                      title: Text('${item['billing_month']}/${item['billing_year']} • ${item['tenant']?['full_name'] ?? ''}'),
                      subtitle: Text('Payable: ${Formatters.currency(item['total_payable'])} | Due: ${Formatters.currency(item['remaining_balance'])}'),
                      trailing: StatusBadge(status: item['status'].toString()),
                    ),
                  );
                }),
              ],
            ),
    );
  }
}
