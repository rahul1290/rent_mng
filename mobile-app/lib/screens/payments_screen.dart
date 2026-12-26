import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:url_launcher/url_launcher.dart';
import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../providers/auth_provider.dart';
import '../widgets/stat_tile.dart';

class PaymentsScreen extends ConsumerStatefulWidget {
  const PaymentsScreen({super.key});

  @override
  ConsumerState<PaymentsScreen> createState() => _PaymentsScreenState();
}

class _PaymentsScreenState extends ConsumerState<PaymentsScreen> {
  List<Map<String, dynamic>> _payments = [];
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() => _loading = true);
    try {
      final data = await ref.read(apiClientProvider).get('/payments');
      if (!mounted) return;
      setState(() {
        _payments = (data as List).map((e) => Map<String, dynamic>.from(e as Map)).toList();
        _loading = false;
      });
    } catch (_) {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _sendWhatsApp(int paymentId) async {
    final data = await ref.read(apiClientProvider).get('/whatsapp/payment/$paymentId') as Map<String, dynamic>;
    final uri = Uri.parse(data['whatsapp_url'].toString());
    await launchUrl(uri, mode: LaunchMode.externalApplication);
  }

  Future<void> _openEditPaymentDialog(Map<String, dynamic> p) async {
    final amountCtrl = TextEditingController(text: p['amount']?.toString() ?? '');
    final dateCtrl = TextEditingController(text: Formatters.shortDate(p['payment_date']?.toString()));
    final refCtrl = TextEditingController(text: p['transaction_reference']?.toString() ?? '');
    final remCtrl = TextEditingController(text: p['remarks']?.toString() ?? '');
    String cat = (p['category'] ?? 'both').toString();
    String mode = (p['payment_mode'] ?? 'upi').toString();
    String? dialogError;

    final saved = await showDialog<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setDialogState) => AlertDialog(
          title: Text('Edit ${p['receipt_number']}'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                if (dialogError != null)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: Text(dialogError!, style: const TextStyle(color: AppTheme.pendingRed, fontSize: 12)),
                  ),
                TextField(controller: amountCtrl, keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Amount (₹) *')),
                const SizedBox(height: 8),
                TextField(controller: dateCtrl, decoration: const InputDecoration(labelText: 'Date (YYYY-MM-DD) *')),
                const SizedBox(height: 8),
                DropdownButtonFormField<String>(
                  initialValue: cat,
                  decoration: const InputDecoration(labelText: 'Category'),
                  items: const [
                    DropdownMenuItem(value: 'both', child: Text('Rent & Electricity')),
                    DropdownMenuItem(value: 'rent', child: Text('Rent Only')),
                    DropdownMenuItem(value: 'electricity', child: Text('Electricity Only')),
                    DropdownMenuItem(value: 'advance', child: Text('Advance Deposit')),
                    DropdownMenuItem(value: 'other', child: Text('Other Charges')),
                  ],
                  onChanged: (v) => setDialogState(() => cat = v ?? cat),
                ),
                const SizedBox(height: 8),
                DropdownButtonFormField<String>(
                  initialValue: mode,
                  decoration: const InputDecoration(labelText: 'Mode'),
                  items: const [
                    DropdownMenuItem(value: 'upi', child: Text('UPI')),
                    DropdownMenuItem(value: 'cash', child: Text('Cash')),
                    DropdownMenuItem(value: 'bank_transfer', child: Text('Bank Transfer')),
                    DropdownMenuItem(value: 'other', child: Text('Other')),
                  ],
                  onChanged: (v) => setDialogState(() => mode = v ?? mode),
                ),
                const SizedBox(height: 8),
                TextField(controller: refCtrl, decoration: const InputDecoration(labelText: 'Transaction Reference')),
                const SizedBox(height: 8),
                TextField(controller: remCtrl, decoration: const InputDecoration(labelText: 'Remarks')),
              ],
            ),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
            FilledButton(
              onPressed: () async {
                try {
                  await ref.read(apiClientProvider).put('/payments/${p['id']}', data: {
                    'amount': double.parse(amountCtrl.text),
                    'payment_date': dateCtrl.text.trim(),
                    'category': cat,
                    'payment_mode': mode,
                    'transaction_reference': refCtrl.text.trim().isEmpty ? null : refCtrl.text.trim(),
                    'remarks': remCtrl.text.trim().isEmpty ? null : remCtrl.text.trim(),
                  });
                  if (ctx.mounted) Navigator.pop(ctx, true);
                } catch (e) {
                  setDialogState(() => dialogError = e.toString());
                }
              },
              child: const Text('Update'),
            ),
          ],
        ),
      ),
    );
    if (saved == true) {
      await _load();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Payment updated!')));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Payments', style: TextStyle(fontWeight: FontWeight.bold))),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const RecordPaymentScreen())).then((_) => _load()),
        backgroundColor: AppTheme.primaryIndigo,
        foregroundColor: Colors.white,
        icon: const Icon(Icons.add),
        label: const Text('Collect Payment'),
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _payments.isEmpty
              ? const EmptyStateView(icon: Icons.payments_outlined, title: 'No payments yet', subtitle: 'Tap Collect Payment to record rent or electricity.')
              : RefreshIndicator(
                  onRefresh: _load,
                  child: ListView.builder(
                    padding: const EdgeInsets.fromLTRB(16, 8, 16, 80),
                    itemCount: _payments.length,
                    itemBuilder: (_, i) {
                      final p = _payments[i];
                      final isReversed = p['is_reversed'] == true;
                      return Card(
                        margin: const EdgeInsets.only(bottom: 10),
                        child: ListTile(
                          title: Text(
                            '${p['tenant']?['full_name'] ?? '-'} • Room ${p['room']?['room_number'] ?? '-'}',
                            style: const TextStyle(fontWeight: FontWeight.bold),
                          ),
                          subtitle: Text(
                            '${Formatters.shortDate(p['payment_date']?.toString())} • ${p['category']} (${p['payment_mode']})${isReversed ? ' • Reversed' : ''}',
                          ),
                          trailing: Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Text(Formatters.currency(p['amount']), style: const TextStyle(fontWeight: FontWeight.bold, fontSize: 15)),
                              if (!isReversed && ((p['amount'] as num?) ?? 0) > 0) ...[
                                IconButton(
                                  tooltip: 'Edit Payment',
                                  icon: const Icon(Icons.edit_outlined, size: 20, color: AppTheme.primaryIndigo),
                                  onPressed: () => _openEditPaymentDialog(p),
                                ),
                                IconButton(
                                  icon: const Icon(Icons.chat_outlined, color: AppTheme.paidGreen),
                                  onPressed: () => _sendWhatsApp(p['id'] as int),
                                ),
                              ],
                            ],
                          ),
                        ),
                      );
                    },
                  ),
                ),
    );
  }
}

class RecordPaymentScreen extends ConsumerStatefulWidget {
  final String initialCategory;

  const RecordPaymentScreen({super.key, this.initialCategory = 'both'});

  @override
  ConsumerState<RecordPaymentScreen> createState() => _RecordPaymentScreenState();
}

class _RecordPaymentScreenState extends ConsumerState<RecordPaymentScreen> {
  final _formKey = GlobalKey<FormState>();
  final _amountCtrl = TextEditingController();
  final _refCtrl = TextEditingController();
  final _remarksCtrl = TextEditingController();

  List<Map<String, dynamic>> _tenants = [];
  int? _tenantId;
  late String _category;
  String _mode = 'upi';
  bool _saving = false;
  String? _error;
  String? _whatsappUrl;

  @override
  void initState() {
    super.initState();
    _category = widget.initialCategory;
    ref.read(apiClientProvider).get('/tenants').then((data) {
      if (!mounted) return;
      setState(() {
        _tenants = (data as List).map((e) => Map<String, dynamic>.from(e as Map)).toList();
      });
    });
  }

  Future<void> _save() async {
    if (!_formKey.currentState!.validate() || _tenantId == null) return;
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      final res = await ref.read(apiClientProvider).post('/payments', data: {
        'tenant_id': _tenantId,
        'payment_date': DateTime.now().toIso8601String().substring(0, 10),
        'amount': double.parse(_amountCtrl.text),
        'category': _category,
        'payment_mode': _mode,
        'transaction_reference': _refCtrl.text.trim().isEmpty ? null : _refCtrl.text.trim(),
        'remarks': _remarksCtrl.text.trim().isEmpty ? null : _remarksCtrl.text.trim(),
      }) as Map<String, dynamic>;

      if (!mounted) return;
      setState(() {
        _saving = false;
        _whatsappUrl = res['whatsapp']?['whatsapp_url']?.toString();
        _amountCtrl.clear();
      });
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Payment recorded successfully!')),
      );
    } catch (e) {
      if (mounted) {
        setState(() {
          _error = e.toString();
          _saving = false;
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Collect Payment')),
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
            if (_whatsappUrl != null)
              Card(
                color: const Color(0xFFECFDF5),
                child: ListTile(
                  leading: const Icon(Icons.check_circle, color: AppTheme.paidGreen),
                  title: const Text('Payment saved!'),
                  subtitle: const Text('Tap to send WhatsApp confirmation'),
                  trailing: FilledButton(
                    onPressed: () => launchUrl(Uri.parse(_whatsappUrl!), mode: LaunchMode.externalApplication),
                    style: FilledButton.styleFrom(backgroundColor: AppTheme.paidGreen),
                    child: const Text('WhatsApp'),
                  ),
                ),
              ),
            DropdownButtonFormField<int>(
              initialValue: _tenantId,
              decoration: const InputDecoration(labelText: 'Tenant *'),
              items: _tenants.map((t) {
                final room = t['current_room'] != null ? ' (Room ${t['current_room']['room_number']})' : '';
                return DropdownMenuItem(value: t['id'] as int, child: Text('${t['full_name']}$room'));
              }).toList(),
              onChanged: (v) => setState(() => _tenantId = v),
              validator: (v) => v == null ? 'Select a tenant' : null,
            ),
            const SizedBox(height: 12),
            TextFormField(
              controller: _amountCtrl,
              keyboardType: TextInputType.number,
              decoration: const InputDecoration(labelText: 'Amount (₹) *'),
              validator: (v) => (v == null || double.tryParse(v) == null || double.parse(v) <= 0) ? 'Enter valid amount' : null,
            ),
            const SizedBox(height: 12),
            DropdownButtonFormField<String>(
              initialValue: _category,
              decoration: const InputDecoration(labelText: 'Payment Category'),
              items: const [
                DropdownMenuItem(value: 'both', child: Text('Rent & Electricity')),
                DropdownMenuItem(value: 'rent', child: Text('Rent Only')),
                DropdownMenuItem(value: 'electricity', child: Text('Electricity Only')),
                DropdownMenuItem(value: 'advance', child: Text('Advance Deposit')),
                DropdownMenuItem(value: 'other', child: Text('Other Charges')),
              ],
              onChanged: (v) => setState(() => _category = v ?? 'both'),
            ),
            const SizedBox(height: 12),
            DropdownButtonFormField<String>(
              initialValue: _mode,
              decoration: const InputDecoration(labelText: 'Payment Mode'),
              items: const [
                DropdownMenuItem(value: 'upi', child: Text('UPI')),
                DropdownMenuItem(value: 'cash', child: Text('Cash')),
                DropdownMenuItem(value: 'bank_transfer', child: Text('Bank Transfer')),
                DropdownMenuItem(value: 'other', child: Text('Other')),
              ],
              onChanged: (v) => setState(() => _mode = v ?? 'upi'),
            ),
            const SizedBox(height: 12),
            TextFormField(controller: _refCtrl, decoration: const InputDecoration(labelText: 'Transaction Reference')),
            const SizedBox(height: 12),
            TextFormField(controller: _remarksCtrl, decoration: const InputDecoration(labelText: 'Remarks')),
            const SizedBox(height: 20),
            FilledButton(
              onPressed: _saving ? null : _save,
              style: FilledButton.styleFrom(backgroundColor: AppTheme.primaryIndigo, padding: const EdgeInsets.symmetric(vertical: 14)),
              child: Text(_saving ? 'Recording...' : 'Record Payment'),
            ),
          ],
        ),
      ),
    );
  }
}
