import 'package:material_ui/material_ui.dart';
import 'package:vendify_pos/config/theme.dart';

/// Shared responsive split-pane POS shell for all 6 industry verticals
/// (Retail, Restaurant, Salon, Clinic, Repair, Wholesale).
///
/// Desktop/Tablet (>= 900px): side-by-side catalog pane + fixed-width cart panel.
/// Compact/Mobile (< 900px): full-width catalog pane + floating cart trigger.
class PosShell extends StatelessWidget {
  final Widget header;
  final Widget? banner;
  final Widget catalogPane;
  final Widget cartPane;
  final double cartWidth;
  final int mobileCartBadgeCount;
  final VoidCallback? onOpenMobileCart;

  const PosShell({
    super.key,
    required this.header,
    required this.catalogPane,
    required this.cartPane,
    this.banner,
    this.cartWidth = 380,
    this.mobileCartBadgeCount = 0,
    this.onOpenMobileCart,
  });

  @override
  Widget build(BuildContext context) {
    final isWide = MediaQuery.of(context).size.width >= 900;

    return Scaffold(
      backgroundColor: AppTheme.background,
      body: SafeArea(
        child: Column(
          children: [
            header,
            if (banner != null) banner!,
            Expanded(
              child: isWide
                  ? Row(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Expanded(child: catalogPane),
                        Container(
                          width: cartWidth,
                          decoration: const BoxDecoration(
                            border: Border(
                              left: BorderSide(color: AppTheme.border),
                            ),
                          ),
                          child: cartPane,
                        ),
                      ],
                    )
                  : catalogPane,
            ),
          ],
        ),
      ),
      floatingActionButton: (!isWide && onOpenMobileCart != null)
          ? FloatingActionButton.extended(
              backgroundColor: AppTheme.primary,
              foregroundColor: Colors.white,
              onPressed: onOpenMobileCart,
              icon: const Icon(Icons.shopping_cart),
              label: Text(
                mobileCartBadgeCount > 0 ? 'Cart ($mobileCartBadgeCount)' : 'Cart',
              ),
            )
          : null,
    );
  }
}
