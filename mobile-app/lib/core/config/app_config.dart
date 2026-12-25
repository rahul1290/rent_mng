class AppConfig {
  static const String apiBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'http://gyanodayvidyaniketan.com/rent_mng/api',
  );
  static const String currencySymbol = '₹';
}
