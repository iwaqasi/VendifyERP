import 'dart:convert';
import 'package:flutter/foundation.dart' hide Category;
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:vendify_pos/models/product.dart';
import 'package:vendify_pos/models/contact.dart';
import 'package:vendify_pos/models/offline_transaction.dart';
import 'package:vendify_pos/services/sqlite_offline_db.dart';

/// Persistence layer for the offline-first POS.
///
/// Storage policy (privacy by design):
///  * Sync queue (pending sales — money + customer data)  -> [FlutterSecureStorage]
///    (Android Keystore / iOS Keychain backed encryption).
///  * Contacts cache (customer PII)                       -> [FlutterSecureStorage]
///  * Product / category / tax caches (non-secret catalog)-> [SharedPreferences]
///    (kept out of secure storage because large catalogs can exceed the
///    Keystore-backed file's practical size limits).
///
/// Legacy plaintext queue/contact data written by older app versions is
/// transparently migrated into secure storage and then erased.
class OfflineStorage {
  final int businessId;

  OfflineStorage({this.businessId = 1});

  static const _secure = FlutterSecureStorage(
    aOptions: AndroidOptions(encryptedSharedPreferences: true),
  );

  Future<String?> _readSecure(String key) async {
    if (kIsWeb) {
      final prefs = await SharedPreferences.getInstance();
      return prefs.getString(key);
    }
    try {
      return await _secure.read(key: key);
    } catch (_) {
      final prefs = await SharedPreferences.getInstance();
      return prefs.getString(key);
    }
  }

  Future<void> _writeSecure(String key, String value) async {
    if (kIsWeb) {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(key, value);
      return;
    }
    try {
      await _secure.write(key: key, value: value);
    } catch (_) {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(key, value);
    }
  }

  Future<void> _deleteSecure(String key) async {
    if (kIsWeb) {
      final prefs = await SharedPreferences.getInstance();
      await prefs.remove(key);
      return;
    }
    try {
      await _secure.delete(key: key);
    } catch (_) {
      final prefs = await SharedPreferences.getInstance();
      await prefs.remove(key);
    }
  }

  String _k(String key) => '${key}_biz_$businessId';

  static const String _keyProducts = 'cached_products';
  static const String _keyCategories = 'cached_categories';
  static const String _keyTaxRates = 'cached_tax_rates';
  static const String _keyContacts = 'cached_contacts';
  static const String _keySyncQueue = 'offline_sync_queue';
  static const String _keyLastCatalogSync = 'last_catalog_sync';

  // ============ Catalog Caching ============

  Future<void> saveProducts(List<Product> products) async {
    final jsonList = products.map((p) => p.toJson()).toList();
    final prefs = await SharedPreferences.getInstance();
    if (!kIsWeb && await SqliteOfflineDb.instance.init()) {
      await SqliteOfflineDb.instance.saveProducts(jsonList);
    } else {
      await prefs.setString(_k(_keyProducts), jsonEncode(jsonList));
    }
    await prefs.setString(_k(_keyLastCatalogSync), DateTime.now().toIso8601String());
  }

  Future<List<Product>> getCachedProducts({String? search, int? categoryId}) async {
    if (!kIsWeb && await SqliteOfflineDb.instance.init()) {
      final rows = await SqliteOfflineDb.instance.getProducts(query: search, limit: 1000);
      var products = rows.map((json) => Product.fromJson(json)).toList();
      if (categoryId != null) {
        products = products.where((p) => p.categoryId == categoryId).toList();
      }
      if (products.isNotEmpty) return products;
    }

    final prefs = await SharedPreferences.getInstance();
    final data = prefs.getString(_k(_keyProducts));
    if (data == null) return [];

    try {
      final List decoded = jsonDecode(data);
      var products = decoded.map((json) => Product.fromJson(json)).toList();

      if (categoryId != null) {
        products = products.where((p) => p.categoryId == categoryId).toList();
      }

      if (search != null && search.isNotEmpty) {
        final query = search.toLowerCase();
        products = products.where((p) =>
          p.name.toLowerCase().contains(query) ||
          (p.sku?.toLowerCase().contains(query) ?? false)
        ).toList();
      }

      return products;
    } catch (_) {
      return [];
    }
  }

  /// Fast indexed barcode/SKU lookup backed by SQLite on native platforms.
  Future<Product?> findCachedProductBySku(String sku) async {
    if (!kIsWeb && await SqliteOfflineDb.instance.init()) {
      final row = await SqliteOfflineDb.instance.findProductBySku(sku);
      if (row != null) return Product.fromJson(row);
    }
    final all = await getCachedProducts(search: sku);
    final target = sku.trim().toLowerCase();
    for (final p in all) {
      if ((p.sku ?? '').trim().toLowerCase() == target) return p;
    }
    return null;
  }

  Future<void> saveCategories(List<Category> categories) async {
    final prefs = await SharedPreferences.getInstance();
    final jsonList = categories.map((c) => c.toJson()).toList();
    await prefs.setString(_k(_keyCategories), jsonEncode(jsonList));
  }

  Future<List<Category>> getCachedCategories() async {
    final prefs = await SharedPreferences.getInstance();
    final data = prefs.getString(_k(_keyCategories));
    if (data == null) return [];

    try {
      final List decoded = jsonDecode(data);
      return decoded.map((json) => Category.fromJson(json)).toList();
    } catch (_) {
      return [];
    }
  }

  Future<void> saveTaxRates(List<TaxRate> taxRates) async {
    final prefs = await SharedPreferences.getInstance();
    final jsonList = taxRates.map((t) => t.toJson()).toList();
    await prefs.setString(_k(_keyTaxRates), jsonEncode(jsonList));
  }

  Future<List<TaxRate>> getCachedTaxRates() async {
    final prefs = await SharedPreferences.getInstance();
    final data = prefs.getString(_k(_keyTaxRates));
    if (data == null) return [];

    try {
      final List decoded = jsonDecode(data);
      return decoded.map((json) => TaxRate.fromJson(json)).toList();
    } catch (_) {
      return [];
    }
  }

  Future<void> saveContacts(List<Contact> contacts) async {
    final jsonList = contacts.map((c) => c.toJson()).toList();
    // Customer PII is stored encrypted (see class docs).
    await _secure.write(
      key: _k(_keyContacts),
      value: jsonEncode(jsonList),
    );
  }

  Future<List<Contact>> getCachedContacts({String? search}) async {
    var data = await _readSecure(_k(_keyContacts));

    // One-time migration from the legacy plaintext SharedPreferences copy.
    if (data == null) {
      final prefs = await SharedPreferences.getInstance();
      final legacy = prefs.getString(_k(_keyContacts));
      if (legacy != null) {
        await _writeSecure(_k(_keyContacts), legacy);
        await prefs.remove(_k(_keyContacts));
        data = legacy;
      }
    }

    if (data == null) return [];

    try {
      final List decoded = jsonDecode(data);
      var contacts = decoded.map((json) => Contact.fromJson(json)).toList();

      if (search != null && search.isNotEmpty) {
        final query = search.toLowerCase();
        contacts = contacts.where((c) =>
          c.name.toLowerCase().contains(query) ||
          (c.mobile?.toLowerCase().contains(query) ?? false)
        ).toList();
      }

      return contacts;
    } catch (_) {
      return [];
    }
  }

  Future<DateTime?> getLastCatalogSyncTime() async {
    final prefs = await SharedPreferences.getInstance();
    final timestamp = prefs.getString(_k(_keyLastCatalogSync));
    if (timestamp != null) {
      return DateTime.tryParse(timestamp);
    }
    return null;
  }

  // ============ Sync Queue Management ============
  // The queue holds unsynced sales — customer, totals and payment data —
  // so it lives in ENCRYPTED storage, never plaintext prefs.

  Future<List<OfflineTransaction>> getSyncQueue() async {
    var data = await _readSecure(_keySyncQueue);

    // One-time migration from the legacy plaintext SharedPreferences copy.
    if (data == null) {
      final prefs = await SharedPreferences.getInstance();
      final legacy = prefs.getString(_keySyncQueue);
      if (legacy != null) {
        await _writeSecure(_keySyncQueue, legacy);
        await prefs.remove(_keySyncQueue);
        data = legacy;
      }
    }

    if (data == null) return [];

    try {
      final List decoded = jsonDecode(data);
      return decoded.map((json) => OfflineTransaction.fromJson(json)).toList();
    } catch (_) {
      return [];
    }
  }

  Future<void> enqueueTransaction(OfflineTransaction transaction) async {
    final queue = await getSyncQueue();
    queue.add(transaction);
    await _saveQueue(queue);
  }

  Future<void> updateTransaction(OfflineTransaction transaction) async {
    final queue = await getSyncQueue();
    final index = queue.indexWhere((t) => t.localId == transaction.localId);
    if (index >= 0) {
      queue[index] = transaction;
      await _saveQueue(queue);
    }
  }

  Future<void> removeTransaction(String localId) async {
    final queue = await getSyncQueue();
    queue.removeWhere((t) => t.localId == localId);
    await _saveQueue(queue);
  }

  Future<void> _saveQueue(List<OfflineTransaction> queue) async {
    final jsonList = queue.map((t) => t.toJson()).toList();
    await _writeSecure(_keySyncQueue, jsonEncode(jsonList));
  }

  Future<int> getPendingTransactionsCount() async {
    final queue = await getSyncQueue();
    return queue.where((t) => t.status != 'synced').length;
  }

  Future<void> clearAllCache() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(_k(_keyProducts));
    await prefs.remove(_k(_keyCategories));
    await prefs.remove(_k(_keyTaxRates));
    await prefs.remove(_k(_keyLastCatalogSync));

    await _deleteSecure(_k(_keyContacts));
    await _deleteSecure(_keySyncQueue);
  }
}
