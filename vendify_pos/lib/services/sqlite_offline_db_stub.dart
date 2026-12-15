/// Web stub for SQLite offline database (Web falls back to SharedPreferences).
class SqliteOfflineDb {
  static final SqliteOfflineDb instance = SqliteOfflineDb._();
  SqliteOfflineDb._();

  bool get isSupported => false;

  Future<bool> init() async => false;

  Future<void> saveProducts(List<Map<String, dynamic>> products) async {}
  Future<List<Map<String, dynamic>>> getProducts({String? query, int limit = 500}) async => [];
  Future<Map<String, dynamic>?> findProductBySku(String sku) async => null;

  Future<void> saveContacts(List<Map<String, dynamic>> contacts) async {}
  Future<List<Map<String, dynamic>>> getContacts({String? query, int limit = 200}) async => [];

  Future<void> upsertOfflineTransaction(String localId, String status, String payloadJson) async {}
  Future<List<String>> getOfflineTransactionPayloads() async => [];
  Future<void> deleteOfflineTransaction(String localId) async {}
  Future<int> countPendingTransactions() async => 0;
  Future<void> clearCache() async {}
}
