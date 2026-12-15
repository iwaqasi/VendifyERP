import 'dart:convert';
import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'thermal_print_transport_stub.dart'
    if (dart.library.io) 'thermal_print_transport_io.dart' as transport;

/// Configuration for a direct ESC/POS network thermal printer & cash drawer.
class ThermalPrinterConfig {
  final bool enabled;
  final String host;
  final int port;
  final bool autoOpenDrawer;
  final int lineWidth; // 48 chars for 80mm, 32 chars for 58mm

  const ThermalPrinterConfig({
    this.enabled = false,
    this.host = '',
    this.port = 9100,
    this.autoOpenDrawer = true,
    this.lineWidth = 48,
  });

  bool get isConfigured => enabled && host.trim().isNotEmpty && port > 0;
}

/// Pure-Dart ESC/POS thermal receipt builder & cash drawer controller.
///
/// Works natively over TCP/9100 on Windows/Android/iOS/macOS/Linux (Epson TM-T20,
/// Star, Bixolon, Rongta, XPrinter) and safely degrades on Web.
class ThermalPrintService {
  static const String _enabledKey = 'thermal_printer_enabled';
  static const String _hostKey = 'thermal_printer_host';
  static const String _portKey = 'thermal_printer_port';
  static const String _autoDrawerKey = 'thermal_auto_open_drawer';

  // Standard ESC/POS command bytes
  static const List<int> _cmdInit = [0x1B, 0x40]; // ESC @
  static const List<int> _cmdAlignLeft = [0x1B, 0x61, 0x00];
  static const List<int> _cmdAlignCenter = [0x1B, 0x61, 0x01];
  static const List<int> _cmdBoldOn = [0x1B, 0x45, 0x01];
  static const List<int> _cmdBoldOff = [0x1B, 0x45, 0x00];
  static const List<int> _cmdDoubleOn = [0x1D, 0x21, 0x11]; // 2x width & height
  static const List<int> _cmdNormalSize = [0x1D, 0x21, 0x00];
  static const List<int> _cmdPartialCut = [0x1D, 0x56, 0x42, 0x00]; // GS V 66 0
  static const List<int> _cmdDrawerKickPin2 = [0x1B, 0x70, 0x00, 0x19, 0xFA]; // ESC p 0 25 250

  Future<ThermalPrinterConfig> loadConfig({int lineWidth = 48}) async {
    final prefs = await SharedPreferences.getInstance();
    return ThermalPrinterConfig(
      enabled: prefs.getBool(_enabledKey) ?? false,
      host: prefs.getString(_hostKey) ?? '',
      port: prefs.getInt(_portKey) ?? 9100,
      autoOpenDrawer: prefs.getBool(_autoDrawerKey) ?? true,
      lineWidth: lineWidth,
    );
  }

  Future<void> saveConfig(ThermalPrinterConfig config) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setBool(_enabledKey, config.enabled);
    await prefs.setString(_hostKey, config.host.trim());
    await prefs.setInt(_portKey, config.port);
    await prefs.setBool(_autoDrawerKey, config.autoOpenDrawer);
  }

  /// Sends ESC/POS cash drawer kick pulse (pin 2) to the configured thermal printer.
  Future<void> openCashDrawer({ThermalPrinterConfig? overrideConfig}) async {
    if (kIsWeb) return;
    final config = overrideConfig ?? await loadConfig();
    if (!config.isConfigured) {
      throw StateError('Thermal printer IP is not configured.');
    }
    await transport.sendRawEscPosBytes(
      host: config.host,
      port: config.port,
      bytes: [..._cmdInit, ..._cmdDrawerKickPin2],
    );
  }

  /// Prints a short test slip to verify network printer connectivity.
  Future<void> printTestSlip({ThermalPrinterConfig? overrideConfig}) async {
    final config = overrideConfig ?? await loadConfig();
    if (!config.isConfigured) {
      throw StateError('Enter a valid printer IP address first.');
    }
    final bytes = buildSlipBytes(
      title: 'VENDIFY POS TEST PRINT',
      content: 'Printer: ${config.host}:${config.port}\n'
          'Status:  Connected OK\n'
          'Time:    ${DateTime.now().toString().substring(0, 19)}\n',
      lineWidth: config.lineWidth,
      kickDrawer: false,
    );
    await transport.sendRawEscPosBytes(
      host: config.host,
      port: config.port,
      bytes: bytes,
    );
  }

  /// Builds raw ESC/POS bytes for a full POS receipt.
  List<int> buildReceiptBytes({
    required String businessName,
    required String invoiceNumber,
    required String invoicePrefix,
    required String dateTime,
    required String customerName,
    required List<Map<String, dynamic>> items,
    required String subtotal,
    String? tax,
    String? discount,
    required String grandTotal,
    required List<Map<String, dynamic>> payments,
    String? change,
    required String footer,
    String currencySymbol = 'KD',
    int lineWidth = 48,
    bool kickDrawer = false,
  }) {
    final out = <int>[];
    final divider = '-' * lineWidth;
    final heavyDivider = '=' * lineWidth;

    void writeLine(String text) {
      out.addAll(latin1.encode(_sanitizeAscii(text)));
      out.add(0x0A);
    }

    String pair(String left, String right) {
      final cleanL = _sanitizeAscii(left);
      final cleanR = _sanitizeAscii(right);
      final spaces = lineWidth - cleanL.length - cleanR.length;
      if (spaces >= 1) {
        return '$cleanL${' ' * spaces}$cleanR';
      }
      final maxL = (lineWidth - cleanR.length - 1).clamp(4, lineWidth);
      final truncated = cleanL.length > maxL ? cleanL.substring(0, maxL) : cleanL;
      return '$truncated $cleanR';
    }

    out.addAll(_cmdInit);
    out.addAll(_cmdAlignCenter);
    out.addAll(_cmdBoldOn);
    out.addAll(_cmdDoubleOn);
    writeLine(businessName);
    out.addAll(_cmdNormalSize);
    out.addAll(_cmdBoldOff);
    writeLine('$invoicePrefix$invoiceNumber');
    writeLine(dateTime);
    writeLine('Customer: $customerName');

    out.addAll(_cmdAlignLeft);
    writeLine(divider);

    for (final item in items) {
      final name = item['name']?.toString() ?? 'Item';
      final qty = item['quantity']?.toString() ?? '1';
      final unitPrice = item['unit_price']?.toString() ?? '0.000';
      final lineTotal = item['line_total']?.toString() ?? '0.000';
      writeLine(name);
      writeLine(pair('  $qty x $currencySymbol $unitPrice', '$currencySymbol $lineTotal'));
    }

    writeLine(divider);
    writeLine(pair('Subtotal', '$currencySymbol $subtotal'));
    if (tax != null && tax.isNotEmpty) {
      writeLine(pair('Tax', '$currencySymbol $tax'));
    }
    if (discount != null && discount.isNotEmpty) {
      writeLine(pair('Discount', '-$currencySymbol $discount'));
    }

    writeLine(heavyDivider);
    out.addAll(_cmdBoldOn);
    writeLine(pair('TOTAL', '$currencySymbol $grandTotal'));
    out.addAll(_cmdBoldOff);
    writeLine(heavyDivider);

    for (final p in payments) {
      final method = p['method']?.toString() ?? 'Cash';
      final amount = p['amount']?.toString() ?? '0.000';
      writeLine(pair(method, '$currencySymbol $amount'));
    }
    if (change != null && change.isNotEmpty) {
      writeLine(pair('Change', '$currencySymbol $change'));
    }

    writeLine(divider);
    out.addAll(_cmdAlignCenter);
    writeLine(footer);
    out.addAll([0x0A, 0x0A, 0x0A]);
    out.addAll(_cmdPartialCut);

    if (kickDrawer) {
      out.addAll(_cmdDrawerKickPin2);
    }

    return out;
  }

  /// Builds raw ESC/POS bytes for a plain-text operational slip (X-Out / Z-Out / Test).
  List<int> buildSlipBytes({
    required String title,
    required String content,
    int lineWidth = 48,
    bool kickDrawer = false,
  }) {
    final out = <int>[];
    out.addAll(_cmdInit);
    out.addAll(_cmdAlignCenter);
    out.addAll(_cmdBoldOn);
    out.addAll(latin1.encode('${_sanitizeAscii(title)}\n'));
    out.addAll(_cmdBoldOff);
    out.addAll(_cmdAlignLeft);
    out.addAll(latin1.encode('${'=' * lineWidth}\n'));
    for (final line in content.split('\n')) {
      out.addAll(latin1.encode('${_sanitizeAscii(line)}\n'));
    }
    out.addAll([0x0A, 0x0A, 0x0A]);
    out.addAll(_cmdPartialCut);
    if (kickDrawer) {
      out.addAll(_cmdDrawerKickPin2);
    }
    return out;
  }

  /// Sends a receipt directly to the configured network thermal printer.
  Future<bool> printReceiptIfEnabled({
    required String businessName,
    required String invoiceNumber,
    required String invoicePrefix,
    required String dateTime,
    required String customerName,
    required List<Map<String, dynamic>> items,
    required String subtotal,
    String? tax,
    String? discount,
    required String grandTotal,
    required List<Map<String, dynamic>> payments,
    String? change,
    required String footer,
    String currencySymbol = 'KD',
    int lineWidth = 48,
    int copies = 1,
  }) async {
    if (kIsWeb) return false;
    final config = await loadConfig(lineWidth: lineWidth);
    if (!config.isConfigured) return false;

    final hasCash = payments.any(
      (p) => (p['method']?.toString().toLowerCase() ?? '').contains('cash'),
    );

    final bytes = buildReceiptBytes(
      businessName: businessName,
      invoiceNumber: invoiceNumber,
      invoicePrefix: invoicePrefix,
      dateTime: dateTime,
      customerName: customerName,
      items: items,
      subtotal: subtotal,
      tax: tax,
      discount: discount,
      grandTotal: grandTotal,
      payments: payments,
      change: change,
      footer: footer,
      currencySymbol: currencySymbol,
      lineWidth: lineWidth,
      kickDrawer: config.autoOpenDrawer && hasCash,
    );

    final count = copies.clamp(1, 5);
    for (var i = 0; i < count; i++) {
      await transport.sendRawEscPosBytes(
        host: config.host,
        port: config.port,
        bytes: bytes,
      );
    }
    return true;
  }

  String _sanitizeAscii(String input) {
    // Keep printable ASCII so ESC/POS printers never output garbled UTF-8 bytes
    return input.replaceAll(RegExp(r'[^\x20-\x7E]'), '?');
  }
}
