import 'package:flutter/material.dart';
import '../core/theme/app_theme.dart';

class StatusBadge extends StatelessWidget {
  final String status;

  const StatusBadge({super.key, required this.status});

  @override
  Widget build(BuildContext context) {
    final s = status.toLowerCase();
    Color color = AppTheme.vacantGrey;
    String label = status;

    if (s == 'paid' || s == 'active') {
      color = AppTheme.paidGreen;
      label = s == 'paid' ? 'Paid' : 'Active';
    } else if (s == 'partially_paid' || s == 'maintenance') {
      color = AppTheme.partialOrange;
      label = s == 'partially_paid' ? 'Partial' : 'Maintenance';
    } else if (s == 'pending' || s == 'finalized') {
      color = AppTheme.pendingRed;
      label = 'Pending';
    } else if (s == 'occupied') {
      color = AppTheme.primaryIndigo;
      label = 'Occupied';
    } else if (s == 'not_generated') {
      color = AppTheme.vacantGrey;
      label = 'Not Gen';
    } else if (s == 'vacant') {
      color = AppTheme.vacantGrey;
      label = 'Vacant';
    } else if (s == 'moved_out') {
      color = AppTheme.vacantGrey;
      label = 'Moved Out';
    }

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: color.withValues(alpha: 0.35)),
      ),
      child: Text(
        label,
        style: TextStyle(color: color, fontSize: 11, fontWeight: FontWeight.w600),
      ),
    );
  }
}
