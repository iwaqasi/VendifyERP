import 'package:material_ui/material_ui.dart';
import 'package:vendify_pos/config/theme.dart';
import 'package:vendify_pos/screens/pos/widgets/locale_toggle_button.dart';
import 'package:vendify_pos/screens/pos/widgets/sync_status_badge.dart';

/// Unified, single-source-of-truth POS header bar shared across all 6 industry verticals
/// (Retail, Repair Shop, Salon & Spa, Restaurant, Clinic, Wholesale).
///
/// Guarantees every tenant has instant access to Previous Invoices, Daily Register,
/// Inventory, Print/Thermal Settings, Sync Center, Settings & OTA Updates,
/// Locale toggle, and Logout — eliminating per-vertical feature drift.
class PosTopBar extends StatelessWidget {
  final String brandTitle;
  final String verticalLabel;
  final IconData verticalIcon;
  final Color accentColor;
  final Widget? primaryAction;
  final List<Widget> extraActions;
  final VoidCallback onInvoices;
  final VoidCallback onRegister;
  final VoidCallback onInventory;
  final VoidCallback onPrintSettings;
  final VoidCallback onSyncCenter;
  final VoidCallback onSettings;
  final VoidCallback onLogout;
  final bool showSyncBadge;

  const PosTopBar({
    super.key,
    this.brandTitle = 'VendifyERP',
    required this.verticalLabel,
    required this.verticalIcon,
    required this.accentColor,
    this.primaryAction,
    this.extraActions = const [],
    required this.onInvoices,
    required this.onRegister,
    required this.onInventory,
    required this.onPrintSettings,
    required this.onSyncCenter,
    required this.onSettings,
    required this.onLogout,
    this.showSyncBadge = true,
  });

  @override
  Widget build(BuildContext context) {
    return Container(
      height: 56,
      padding: const EdgeInsets.symmetric(horizontal: AppTheme.md),
      decoration: const BoxDecoration(
        color: AppTheme.surface,
        border: Border(bottom: BorderSide(color: AppTheme.border)),
      ),
      child: Row(
        children: [
          Container(
            width: 36,
            height: 36,
            decoration: BoxDecoration(
              shape: BoxShape.circle,
              color: accentColor.withValues(alpha: 0.12),
            ),
            child: Icon(verticalIcon, color: accentColor, size: 20),
          ),
          const SizedBox(width: 10),
          Text(
            brandTitle,
            style: const TextStyle(
              fontSize: 17,
              fontWeight: FontWeight.bold,
              color: AppTheme.textPrimary,
            ),
          ),
          const SizedBox(width: 10),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
            decoration: BoxDecoration(
              color: accentColor.withValues(alpha: 0.12),
              borderRadius: BorderRadius.circular(4),
            ),
            child: Text(
              verticalLabel,
              style: TextStyle(
                fontSize: 10,
                fontWeight: FontWeight.bold,
                color: accentColor,
              ),
            ),
          ),
          const Spacer(),
          if (primaryAction != null) ...[
            primaryAction!,
            const SizedBox(width: 8),
          ],
          ...extraActions,
          OutlinedButton.icon(
            onPressed: onInvoices,
            icon: const Icon(Icons.receipt_long, size: 17, color: AppTheme.primary),
            label: const Text(
              'Invoices',
              style: TextStyle(color: AppTheme.textPrimary, fontSize: 13),
            ),
            style: OutlinedButton.styleFrom(
              side: const BorderSide(color: AppTheme.border),
              padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
            ),
          ),
          const SizedBox(width: 6),
          IconButton(
            icon: const Icon(Icons.account_balance_wallet, color: AppTheme.textSecondary, size: 21),
            onPressed: onRegister,
            tooltip: 'Daily Register',
          ),
          IconButton(
            icon: const Icon(Icons.inventory_2_outlined, color: AppTheme.textSecondary, size: 21),
            onPressed: onInventory,
            tooltip: 'Inventory',
          ),
          IconButton(
            icon: const Icon(Icons.print_outlined, color: AppTheme.textSecondary, size: 21),
            onPressed: onPrintSettings,
            tooltip: 'Print & Thermal Settings',
          ),
          if (showSyncBadge) ...[
            const SizedBox(width: 4),
            const SyncStatusBadge(),
          ],
          IconButton(
            icon: const Icon(Icons.sync_alt, color: AppTheme.textSecondary, size: 20),
            onPressed: onSyncCenter,
            tooltip: 'Sync Center',
          ),
          IconButton(
            icon: const Icon(Icons.settings_outlined, color: AppTheme.textPrimary, size: 22),
            onPressed: onSettings,
            tooltip: 'Settings & Updates',
          ),
          const SizedBox(width: 4),
          const LocaleToggleButton(),
          const SizedBox(width: 4),
          IconButton(
            icon: const Icon(Icons.logout, color: AppTheme.textSecondary, size: 21),
            onPressed: onLogout,
            tooltip: 'Logout',
          ),
        ],
      ),
    );
  }
}
