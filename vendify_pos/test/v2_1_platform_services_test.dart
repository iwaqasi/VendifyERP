import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:vendify_pos/services/thermal_print_service.dart';
import 'package:vendify_pos/services/update_service.dart';
import 'package:vendify_pos/services/shift_report_formatter.dart';
import 'package:vendify_pos/screens/pos/widgets/pos_shell.dart';

void main() {
  group('ThermalPrintService ESC/POS builder', () {
    test('builds valid ESC/POS receipt bytes with header, totals, cut, and cash drawer pulse', () {
      final service = ThermalPrintService();
      final bytes = service.buildReceiptBytes(
        businessName: 'Sun Beam Salon',
        invoiceNumber: '0042',
        invoicePrefix: 'INV-',
        dateTime: '2026-12-15 22:00:00',
        customerName: 'Walk-in Customer',
        items: [
          {'name': 'Haircut', 'quantity': '1', 'unit_price': '10.000', 'line_total': '10.000'},
        ],
        subtotal: '10.000',
        grandTotal: '10.000',
        payments: [
          {'method': 'Cash', 'amount': '10.000'},
        ],
        footer: 'Thank you!',
        currencySymbol: 'KD',
        lineWidth: 48,
        kickDrawer: true,
      );

      // Starts with ESC @ (init)
      expect(bytes.sublist(0, 2), [0x1B, 0x40]);
      // Ends with ESC p 0 25 250 (drawer kick)
      expect(bytes.sublist(bytes.length - 5), [0x1B, 0x70, 0x00, 0x19, 0xFA]);
      final text = String.fromCharCodes(bytes);
      expect(text, contains('Sun Beam Salon'));
      expect(text, contains('INV-0042'));
      expect(text, contains('KD 10.000'));
    });

    test('omits cash drawer pulse when kickDrawer is false', () {
      final service = ThermalPrintService();
      final bytes = service.buildSlipBytes(
        title: 'X-OUT REPORT',
        content: 'Total: KD 50.000',
        kickDrawer: false,
      );
      // Ends with GS V 66 0 (partial cut)
      expect(bytes.sublist(bytes.length - 4), [0x1D, 0x56, 0x42, 0x00]);
    });
  });

  group('UpdateService', () {
    test('resolves /version.json from /api base URL', () {
      expect(
        UpdateService.resolveVersionUrl('https://erp.arksoftsolutions.com/api'),
        'https://erp.arksoftsolutions.com/version.json',
      );
      expect(
        UpdateService.resolveVersionUrl('https://erp.arksoftsolutions.com/api/'),
        'https://erp.arksoftsolutions.com/version.json',
      );
    });

    test('UpdateInfo.hasUpdate compares build numbers accurately', () {
      const newer = UpdateInfo(
        currentVersion: '2.0.0',
        currentBuild: 5,
        latestVersion: '2.1.0',
        latestBuild: 6,
        releaseNotes: 'ESC/POS + SQLite',
        releaseDate: '2026-12-15',
        downloadUrl: 'https://erp.arksoftsolutions.com/download/windows',
      );
      expect(newer.hasUpdate, isTrue);

      const same = UpdateInfo(
        currentVersion: '2.1.0',
        currentBuild: 6,
        latestVersion: '2.1.0',
        latestBuild: 6,
        releaseNotes: '',
        releaseDate: '2026-12-15',
        downloadUrl: '',
      );
      expect(same.hasUpdate, isFalse);
    });
  });

  group('ShiftReportFormatter', () {
    test('formats Z-Out report with cash variance calculation', () {
      final slip = ShiftReportFormatter.formatShiftSlip(
        reportType: 'Z-OUT REPORT',
        businessName: 'VendifyERP',
        cashierName: 'Waqas',
        openedAt: '09:00',
        closedAt: '21:00',
        openingFloat: 50.0,
        cashSales: 120.5,
        cardSales: 80.0,
        otherSales: 0.0,
        refunds: 5.0,
        expectedCash: 165.5,
        countedCash: 165.0,
      );
      expect(slip, contains('Z-OUT REPORT'));
      expect(slip, contains('Total Sales:    KD 200.500'));
      expect(slip, contains('Variance:       KD -0.500'));
    });
  });

  group('PosShell widget', () {
    testWidgets('renders split-pane header, catalog, and cart on wide screens', (tester) async {
      tester.view.physicalSize = const Size(1280, 800);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);

      await tester.pumpWidget(
        const MaterialApp(
          home: PosShell(
            header: Text('POS Header'),
            catalogPane: Text('Catalog Grid'),
            cartPane: Text('Cart Panel'),
          ),
        ),
      );

      expect(find.text('POS Header'), findsOneWidget);
      expect(find.text('Catalog Grid'), findsOneWidget);
      expect(find.text('Cart Panel'), findsOneWidget);
    });
  });
}
