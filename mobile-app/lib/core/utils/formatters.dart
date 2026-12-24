import 'package:intl/intl.dart';
import '../config/app_config.dart';

class Formatters {
  static final NumberFormat _inr = NumberFormat('#,##0.##', 'en_IN');

  static String currency(num? value) {
    return '${AppConfig.currencySymbol}${_inr.format(value ?? 0)}';
  }

  static String shortDate(String? iso) {
    if (iso == null || iso.isEmpty) return '-';
    return iso.length >= 10 ? iso.substring(0, 10) : iso;
  }
}
