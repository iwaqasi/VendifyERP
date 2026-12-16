import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:vendify_pos/screens/pos/widgets/pos_top_bar.dart';

void main() {
  testWidgets('PosTopBar exposes Invoices, Register, Inventory, Print, Sync, Settings, Logout', (tester) async {
    tester.view.physicalSize = const Size(1440, 900);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);

    var invoicesTapped = false;
    var settingsTapped = false;
    var printTapped = false;
    var registerTapped = false;
    var inventoryTapped = false;
    var syncTapped = false;
    var logoutTapped = false;

    await tester.pumpWidget(
      ProviderScope(
        child: MaterialApp(
          home: Scaffold(
            body: PosTopBar(
              verticalLabel: 'REPAIR SHOP',
              verticalIcon: Icons.build,
              accentColor: Colors.orange,
              showSyncBadge: false,
              onInvoices: () => invoicesTapped = true,
              onRegister: () => registerTapped = true,
              onInventory: () => inventoryTapped = true,
              onPrintSettings: () => printTapped = true,
              onSyncCenter: () => syncTapped = true,
              onSettings: () => settingsTapped = true,
              onLogout: () => logoutTapped = true,
            ),
          ),
        ),
      ),
    );

    expect(find.text('REPAIR SHOP'), findsOneWidget);
    expect(find.text('Invoices'), findsOneWidget);

    await tester.tap(find.text('Invoices'));
    await tester.tap(find.byTooltip('Daily Register'));
    await tester.tap(find.byTooltip('Inventory'));
    await tester.tap(find.byTooltip('Print & Thermal Settings'));
    await tester.tap(find.byTooltip('Sync Center'));
    await tester.tap(find.byTooltip('Settings & Updates'));
    await tester.tap(find.byTooltip('Logout'));
    await tester.pump();

    expect(invoicesTapped, isTrue);
    expect(registerTapped, isTrue);
    expect(inventoryTapped, isTrue);
    expect(printTapped, isTrue);
    expect(syncTapped, isTrue);
    expect(settingsTapped, isTrue);
    expect(logoutTapped, isTrue);
  });
}
