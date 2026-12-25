import 'package:dio/dio.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../providers/auth_provider.dart';
import '../widgets/stat_tile.dart';
import '../widgets/status_badge.dart';

class TenantsScreen extends ConsumerStatefulWidget {
  const TenantsScreen({super.key});

  @override
  ConsumerState<TenantsScreen> createState() => _TenantsScreenState();
}

class _TenantsScreenState extends ConsumerState<TenantsScreen> {
  List<Map<String, dynamic>> _tenants = [];
  String _search = '';
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final data = await ref.read(apiClientProvider).get('/tenants', query: _search.isEmpty ? null : {'search': _search});
      if (!mounted) return;
      setState(() {
        _tenants = (data as List).map((e) => Map<String, dynamic>.from(e as Map)).toList();
        _loading = false;
      });
    } catch (_) {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Tenants', style: TextStyle(fontWeight: FontWeight.bold))),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const AddTenantScreen())).then((_) => _load()),
        backgroundColor: AppTheme.primaryIndigo,
        foregroundColor: Colors.white,
        icon: const Icon(Icons.person_add),
        label: const Text('Add Tenant'),
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 8),
            child: TextField(
              decoration: const InputDecoration(hintText: 'Search name or mobile...', prefixIcon: Icon(Icons.search)),
              onChanged: (v) {
                _search = v;
                _load();
              },
            ),
          ),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : _tenants.isEmpty
                    ? const EmptyStateView(icon: Icons.people_outline, title: 'No tenants yet', subtitle: 'Register a tenant using + Add Tenant.')
                    : RefreshIndicator(
                        onRefresh: _load,
                        child: ListView.builder(
                          padding: const EdgeInsets.fromLTRB(16, 4, 16, 80),
                          itemCount: _tenants.length,
                          itemBuilder: (_, i) {
                            final t = _tenants[i];
                            final room = t['current_room'];
                            return Card(
                              margin: const EdgeInsets.only(bottom: 10),
                              child: ListTile(
                                onTap: () => Navigator.push(
                                  context,
                                  MaterialPageRoute(builder: (_) => TenantDetailScreen(tenantId: t['id'] as int)),
                                ).then((_) => _load()),
                                title: Text(t['full_name'].toString(), style: const TextStyle(fontWeight: FontWeight.bold)),
                                subtitle: Text(
                                  '${t['mobile']} • ${room != null ? 'Room ${room['room_number']}' : 'Moved out / Unassigned'}',
                                ),
                                trailing: Row(
                                  mainAxisSize: MainAxisSize.min,
                                  children: [
                                    Column(
                                      mainAxisAlignment: MainAxisAlignment.center,
                                      crossAxisAlignment: CrossAxisAlignment.end,
                                      children: [
                                        Text('Due ${Formatters.currency(t['pending_dues'])}', style: const TextStyle(color: AppTheme.pendingRed, fontSize: 12, fontWeight: FontWeight.bold)),
                                        Text('Adv ${Formatters.currency(t['advance_balance'])}', style: const TextStyle(color: AppTheme.primaryIndigo, fontSize: 11)),
                                      ],
                                    ),
                                    IconButton(
                                      icon: const Icon(Icons.edit_outlined, size: 20),
                                      onPressed: () => Navigator.push(
                                        context,
                                        MaterialPageRoute(builder: (_) => AddTenantScreen(tenant: t)),
                                      ).then((_) => _load()),
                                    ),
                                  ],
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

class AddTenantScreen extends ConsumerStatefulWidget {
  final Map<String, dynamic>? tenant;

  const AddTenantScreen({super.key, this.tenant});

  @override
  ConsumerState<AddTenantScreen> createState() => _AddTenantScreenState();
}

class _AddTenantScreenState extends ConsumerState<AddTenantScreen> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _name;
  late final TextEditingController _mobile;
  late final TextEditingController _altMobile;
  late final TextEditingController _email;
  final _aadhaar = TextEditingController();
  late final TextEditingController _address;
  late final TextEditingController _emergencyName;
  late final TextEditingController _emergencyMobile;
  late final TextEditingController _remarks;
  bool _saving = false;
  String? _error;

  bool get _isEditing => widget.tenant != null;

  @override
  void initState() {
    super.initState();
    final t = widget.tenant;
    _name = TextEditingController(text: t?['full_name']?.toString() ?? '');
    _mobile = TextEditingController(text: t?['mobile']?.toString() ?? '');
    _altMobile = TextEditingController(text: t?['alternate_mobile']?.toString() ?? '');
    _email = TextEditingController(text: t?['email']?.toString() ?? '');
    _address = TextEditingController(text: t?['permanent_address']?.toString() ?? '');
    _emergencyName = TextEditingController(text: t?['emergency_contact_name']?.toString() ?? '');
    _emergencyMobile = TextEditingController(text: t?['emergency_contact_mobile']?.toString() ?? '');
    _remarks = TextEditingController(text: t?['remarks']?.toString() ?? '');
  }

  @override
  void dispose() {
    _name.dispose();
    _mobile.dispose();
    _altMobile.dispose();
    _email.dispose();
    _aadhaar.dispose();
    _address.dispose();
    _emergencyName.dispose();
    _emergencyMobile.dispose();
    _remarks.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    if (!_formKey.currentState!.validate()) return;
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      final payload = <String, dynamic>{
        'full_name': _name.text.trim(),
        'mobile': _mobile.text.trim(),
        'alternate_mobile': _altMobile.text.trim().isEmpty ? null : _altMobile.text.trim(),
        'email': _email.text.trim().isEmpty ? null : _email.text.trim(),
        'permanent_address': _address.text.trim().isEmpty ? null : _address.text.trim(),
        'emergency_contact_name': _emergencyName.text.trim().isEmpty ? null : _emergencyName.text.trim(),
        'emergency_contact_mobile': _emergencyMobile.text.trim().isEmpty ? null : _emergencyMobile.text.trim(),
        'remarks': _remarks.text.trim().isEmpty ? null : _remarks.text.trim(),
      };
      if (_aadhaar.text.trim().isNotEmpty) {
        payload['aadhaar_number'] = _aadhaar.text.trim();
      }

      if (_isEditing) {
        await ref.read(apiClientProvider).put('/tenants/${widget.tenant!['id']}', data: payload);
      } else {
        await ref.read(apiClientProvider).post('/tenants', data: payload);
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
      appBar: AppBar(title: Text(_isEditing ? 'Edit Tenant' : 'Register Tenant')),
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
            TextFormField(
              controller: _name,
              decoration: const InputDecoration(labelText: 'Full Name *'),
              validator: (v) => (v == null || v.isEmpty) ? 'Required' : null,
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _mobile,
              keyboardType: TextInputType.phone,
              decoration: const InputDecoration(labelText: 'Mobile Number *'),
              validator: (v) => (v == null || v.isEmpty) ? 'Required' : null,
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _altMobile,
              keyboardType: TextInputType.phone,
              decoration: const InputDecoration(labelText: 'Alternate Mobile'),
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _email,
              keyboardType: TextInputType.emailAddress,
              decoration: const InputDecoration(labelText: 'Email'),
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _aadhaar,
              keyboardType: TextInputType.number,
              maxLength: 12,
              decoration: InputDecoration(
                labelText: _isEditing
                    ? 'Aadhaar Number (leave blank to keep existing)'
                    : 'Aadhaar Number (12 digits, masked in UI)',
                hintText: widget.tenant?['masked_aadhaar']?.toString(),
              ),
              validator: (v) {
                if (v != null && v.trim().isNotEmpty && !RegExp(r'^\d{12}$').hasMatch(v.trim())) {
                  return 'Enter 12 digits';
                }
                return null;
              },
            ),
            const SizedBox(height: 12),
            TextFormField(controller: _address, maxLines: 2, decoration: const InputDecoration(labelText: 'Permanent Address')),
            const SizedBox(height: 12),
            TextFormField(controller: _emergencyName, decoration: const InputDecoration(labelText: 'Emergency Contact Name')),
            const SizedBox(height: 12),
            TextFormField(
              controller: _emergencyMobile,
              keyboardType: TextInputType.phone,
              decoration: const InputDecoration(labelText: 'Emergency Contact Mobile'),
            ),
            const SizedBox(height: 12),
            TextFormField(controller: _remarks, decoration: const InputDecoration(labelText: 'Remarks')),
            const SizedBox(height: 20),
            FilledButton(
              onPressed: _saving ? null : _save,
              style: FilledButton.styleFrom(backgroundColor: AppTheme.primaryIndigo, padding: const EdgeInsets.symmetric(vertical: 14)),
              child: Text(_saving ? 'Saving...' : (_isEditing ? 'Update Tenant' : 'Register Tenant')),
            ),
          ],
        ),
      ),
    );
  }
}

class TenantDetailScreen extends ConsumerStatefulWidget {
  final int tenantId;
  const TenantDetailScreen({super.key, required this.tenantId});

  @override
  ConsumerState<TenantDetailScreen> createState() => _TenantDetailScreenState();
}

class _TenantDetailScreenState extends ConsumerState<TenantDetailScreen> {
  Map<String, dynamic>? _tenant;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    final data = await ref.read(apiClientProvider).get('/tenants/${widget.tenantId}');
    if (!mounted) return;
    setState(() {
      _tenant = Map<String, dynamic>.from(data as Map);
      _loading = false;
    });
  }

  Future<void> _uploadDocument() async {
    final result = await FilePicker.platform.pickFiles();
    if (result == null || result.files.single.path == null) return;
    final path = result.files.single.path!;
    final formData = FormData.fromMap({
      'document_type': 'aadhaar_front',
      'file': await MultipartFile.fromFile(path, filename: result.files.single.name),
    });
    await ref.read(apiClientProvider).post('/tenants/${widget.tenantId}/documents', data: formData);
    await _load();
  }

  @override
  Widget build(BuildContext context) {
    final docs = _tenant?['documents'] as List? ?? [];
    final tenancies = _tenant?['tenancies'] as List? ?? [];
    final payments = _tenant?['payments'] as List? ?? [];

    return Scaffold(
      appBar: AppBar(
        title: Text(_tenant?['full_name']?.toString() ?? 'Tenant Profile'),
        actions: [
          if (_tenant != null)
            IconButton(
              icon: const Icon(Icons.edit_outlined),
              onPressed: () => Navigator.push(
                context,
                MaterialPageRoute(builder: (_) => AddTenantScreen(tenant: _tenant)),
              ).then((_) => _load()),
            ),
        ],
      ),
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
                        Text(_tenant!['full_name'].toString(), style: const TextStyle(fontSize: 18, fontWeight: FontWeight.bold)),
                        const SizedBox(height: 4),
                        Text('Mobile: ${_tenant!['mobile']}'),
                        if (_tenant!['alternate_mobile'] != null) Text('Alt Mobile: ${_tenant!['alternate_mobile']}'),
                        if (_tenant!['email'] != null) Text('Email: ${_tenant!['email']}'),
                        Text('Aadhaar: ${_tenant!['masked_aadhaar'] ?? 'Not provided'}'),
                        if (_tenant!['permanent_address'] != null) Text('Address: ${_tenant!['permanent_address']}'),
                        const SizedBox(height: 8),
                        Row(
                          mainAxisAlignment: MainAxisAlignment.spaceBetween,
                          children: [
                            Text('Pending: ${Formatters.currency(_tenant!['pending_dues'])}', style: const TextStyle(color: AppTheme.pendingRed, fontWeight: FontWeight.bold)),
                            Text('Advance: ${Formatters.currency(_tenant!['advance_balance'])}', style: const TextStyle(color: AppTheme.primaryIndigo, fontWeight: FontWeight.bold)),
                          ],
                        ),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 14),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    const Text('Private KYC Documents', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                    TextButton.icon(onPressed: _uploadDocument, icon: const Icon(Icons.upload_file), label: const Text('Upload')),
                  ],
                ),
                if (docs.isEmpty)
                  const Text('No documents uploaded.', style: TextStyle(color: Color(0xFF64748B)))
                else
                  ...docs.map((d) {
                    final doc = Map<String, dynamic>.from(d as Map);
                    return Card(
                      child: ListTile(
                        leading: const Icon(Icons.description_outlined),
                        title: Text(doc['original_filename'].toString()),
                        subtitle: Text(doc['document_type'].toString()),
                      ),
                    );
                  }),
                const SizedBox(height: 14),
                const Text('Room Allocations', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                ...tenancies.map((t) {
                  final item = Map<String, dynamic>.from(t as Map);
                  return Card(
                    child: ListTile(
                      title: Text('Room ${item['room']?['room_number'] ?? '-'}'),
                      subtitle: Text('${Formatters.shortDate(item['move_in_date']?.toString())} → ${item['move_out_date'] != null ? Formatters.shortDate(item['move_out_date']?.toString()) : 'Active'}'),
                      trailing: StatusBadge(status: item['status'].toString()),
                    ),
                  );
                }),
                const SizedBox(height: 14),
                const Text('Recent Payments', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                ...payments.map((p) {
                  final item = Map<String, dynamic>.from(p as Map);
                  return Card(
                    child: ListTile(
                      title: Text(item['receipt_number'].toString()),
                      subtitle: Text('${Formatters.shortDate(item['payment_date']?.toString())} • ${item['category']}'),
                      trailing: Text(Formatters.currency(item['amount']), style: const TextStyle(fontWeight: FontWeight.bold)),
                    ),
                  );
                }),
              ],
            ),
    );
  }
}
