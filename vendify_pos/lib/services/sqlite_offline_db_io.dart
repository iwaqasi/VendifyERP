import 'dart:convert';
import 'dart:io';
import 'package:path/path.dart' as p;
import 'package:sqflite/sqflite.dart';
import 'package:sqflite_common_ffi/sqflite_ffi.dart';

/// Indexed SQLite offline database for Vendify POS (Windows, Android, iOS, macOS, Linux).
///
/// Designed to scale cleanly to 50,000+ SKUs with indexed barcode/name search
/// and ACID-safe offline transaction queuing.
class SqliteOfflineDb {
  static final SqliteOfflineDb instance = SqliteOfflineDb._();
  SqliteOfflineDb._();

  Database? _db;
  bool _ffiInitialized = false;

  bool get isSupported =>
      Platform.isAndroid ||
      Platform.isIOS ||
      Platform.isWindows ||
      Platform.isLinux ||
      Platform.isMacOS;

  Future<bool> init() async {
    if (!isSupported) return false;
    if (_db != null && _db!.isOpen) return true;

    try {
      DatabaseFactory factory;
      if (Platform.isWindows || Platform.isLinux || Platform.isMacOS) {
        if (!_ffiInitialized) {
          sqfliteFfiInit();
          _ffiInitialized = true;
        }
        factory = databaseFactoryFfi;
      } else {
        factory = databaseFactory;
      }

      final dbDir = await factory.getDatabasesPath();
      final dbPath = p.join(dbDir, 'vendify_pos_offline.db');

      _db = await factory.openDatabase(
        dbPath,
        options: OpenDatabaseOptions(
          version: 1,
          onCreate: (db, version) async {
            await db.execute('''
              CREATE TABLE products_cache (
                id INTEGER PRIMARY KEY,
                sku TEXT,
                name TEXT,
                category_id INTEGER,
                payload TEXT NOT NULL,
                updated_at INTEGER NOT NULL
              )
            ''');
            await db.execute('CREATE INDEX idx_products_sku ON products_cache(sku)');
            await db.execute('CREATE INDEX idx_products_name ON products_cache(name)');

            await db.execute('''
              CREATE TABLE contacts_cache (
                id INTEGER PRIMARY KEY,
                name TEXT,
                mobile TEXT,
                payload TEXT NOT NULL,
                updated_at INTEGER NOT NULL
              )
            ''');
            await db.execute('CREATE INDEX idx_contacts_mobile ON contacts_cache(mobile)');

            await db.execute('''
              CREATE TABLE offline_transactions (
                local_id TEXT PRIMARY KEY,
                status TEXT NOT NULL,
                payload TEXT NOT NULL,
                created_at INTEGER NOT NULL
              )
            ''');
            await db.execute('CREATE INDEX idx_offline_tx_status ON offline_transactions(status)');
          },
        ),
      );
      return true;
    } catch (_) {
      return false;
    }
  }

  Future<void> saveProducts(List<Map<String, dynamic>> products) async {
    if (!await init() || _db == null) return;
    final now = DateTime.now().millisecondsSinceEpoch;
    await _db!.transaction((txn) async {
      await txn.delete('products_cache');
      final batch = txn.batch();
      for (final item in products) {
        final id = int.tryParse(item['id']?.toString() ?? '') ??
            int.tryParse(item['variation_id']?.toString() ?? '');
        if (id == null) continue;
        batch.insert(
          'products_cache',
          {
            'id': id,
            'sku': (item['sku'] ?? item['sub_sku'] ?? '').toString().toLowerCase(),
            'name': (item['name'] ?? '').toString().toLowerCase(),
            'category_id': int.tryParse(item['category_id']?.toString() ?? ''),
            'payload': jsonEncode(item),
            'updated_at': now,
          },
          conflictAlgorithm: ConflictAlgorithm.replace,
        );
      }
      await batch.commit(noResult: true);
    });
  }

  Future<List<Map<String, dynamic>>> getProducts({String? query, int limit = 500}) async {
    if (!await init() || _db == null) return [];
    final q = query?.trim().toLowerCase() ?? '';
    final rows = q.isEmpty
        ? await _db!.query('products_cache', limit: limit)
        : await _db!.query(
            'products_cache',
            where: 'name LIKE ? OR sku LIKE ?',
            whereArgs: ['%$q%', '%$q%'],
            limit: limit,
          );
    return rows
        .map((r) => Map<String, dynamic>.from(jsonDecode(r['payload'] as String) as Map))
        .toList();
  }

  Future<Map<String, dynamic>?> findProductBySku(String sku) async {
    if (!await init() || _db == null) return null;
    final rows = await _db!.query(
      'products_cache',
      where: 'sku = ?',
      whereArgs: [sku.trim().toLowerCase()],
      limit: 1,
    );
    if (rows.isEmpty) return null;
    return Map<String, dynamic>.from(jsonDecode(rows.first['payload'] as String) as Map);
  }

  Future<void> saveContacts(List<Map<String, dynamic>> contacts) async {
    if (!await init() || _db == null) return;
    final now = DateTime.now().millisecondsSinceEpoch;
    await _db!.transaction((txn) async {
      await txn.delete('contacts_cache');
      final batch = txn.batch();
      for (final item in contacts) {
        final id = int.tryParse(item['id']?.toString() ?? '');
        if (id == null) continue;
        batch.insert(
          'contacts_cache',
          {
            'id': id,
            'name': (item['name'] ?? '').toString().toLowerCase(),
            'mobile': (item['mobile'] ?? '').toString(),
            'payload': jsonEncode(item),
            'updated_at': now,
          },
          conflictAlgorithm: ConflictAlgorithm.replace,
        );
      }
      await batch.commit(noResult: true);
    });
  }

  Future<List<Map<String, dynamic>>> getContacts({String? query, int limit = 200}) async {
    if (!await init() || _db == null) return [];
    final q = query?.trim().toLowerCase() ?? '';
    final rows = q.isEmpty
        ? await _db!.query('contacts_cache', limit: limit)
        : await _db!.query(
            'contacts_cache',
            where: 'name LIKE ? OR mobile LIKE ?',
            whereArgs: ['%$q%', '%$q%'],
            limit: limit,
          );
    return rows
        .map((r) => Map<String, dynamic>.from(jsonDecode(r['payload'] as String) as Map))
        .toList();
  }

  Future<void> upsertOfflineTransaction(String localId, String status, String payloadJson) async {
    if (!await init() || _db == null) return;
    await _db!.insert(
      'offline_transactions',
      {
        'local_id': localId,
        'status': status,
        'payload': payloadJson,
        'created_at': DateTime.now().millisecondsSinceEpoch,
      },
      conflictAlgorithm: ConflictAlgorithm.replace,
    );
  }

  Future<List<String>> getOfflineTransactionPayloads() async {
    if (!await init() || _db == null) return [];
    final rows = await _db!.query('offline_transactions', orderBy: 'created_at ASC');
    return rows.map((r) => r['payload'] as String).toList();
  }

  Future<void> deleteOfflineTransaction(String localId) async {
    if (!await init() || _db == null) return;
    await _db!.delete('offline_transactions', where: 'local_id = ?', whereArgs: [localId]);
  }

  Future<int> countPendingTransactions() async {
    if (!await init() || _db == null) return 0;
    final res = await _db!.rawQuery(
      "SELECT COUNT(*) AS cnt FROM offline_transactions WHERE status = 'pending'",
    );
    return Sqflite.firstIntValue(res) ?? 0;
  }

  Future<void> clearCache() async {
    if (!await init() || _db == null) return;
    await _db!.delete('products_cache');
    await _db!.delete('contacts_cache');
  }
}
