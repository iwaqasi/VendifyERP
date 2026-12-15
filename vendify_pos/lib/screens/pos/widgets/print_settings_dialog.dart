import 'package:flutter/foundation.dart';
import 'package:material_ui/material_ui.dart';
import 'package:vendify_pos/config/theme.dart';
import 'package:vendify_pos/services/print_service.dart';
import 'package:vendify_pos/services/thermal_print_service.dart';

/// Dialog for configuring print settings (paper size, copies, auto-print)
class PrintSettingsDialog extends StatefulWidget {
  const PrintSettingsDialog({super.key});

  /// Show the dialog and return true if settings were changed
  static Future<bool> show(BuildContext context) async {
    final changed = await showDialog<bool>(
      context: context,
      builder: (_) => const PrintSettingsDialog(),
    );
    return changed ?? false;
  }

  @override
  State<PrintSettingsDialog> createState() => _PrintSettingsDialogState();
}

class _PrintSettingsDialogState extends State<PrintSettingsDialog> {
  final PrintService _printService = PrintService();
  final ThermalPrintService _thermalService = ThermalPrintService();
  final TextEditingController _hostController = TextEditingController();
  final TextEditingController _portController = TextEditingController(text: '9100');
  PaperSize _paperSize = PaperSize.thermal80;
  bool _autoPrint = false;
  int _copies = 1;
  bool _thermalEnabled = false;
  bool _autoDrawer = true;
  bool _isTestingThermal = false;
  bool _isLoading = true;

  @override
  void dispose() {
    _hostController.dispose();
    _portController.dispose();
    super.dispose();
  }

  @override
  void initState() {
    super.initState();
    _loadSettings();
  }

  Future<void> _loadSettings() async {
    final paperSize = await _printService.getPaperSize();
    final autoPrint = await _printService.getAutoPrint();
    final copies = await _printService.getCopies();
    final thermal = await _thermalService.loadConfig();
    if (!mounted) return;
    setState(() {
      _paperSize = paperSize;
      _autoPrint = autoPrint;
      _copies = copies;
      _thermalEnabled = thermal.enabled;
      _autoDrawer = thermal.autoOpenDrawer;
      _hostController.text = thermal.host;
      _portController.text = thermal.port.toString();
      _isLoading = false;
    });
  }

  Future<void> _saveSettings() async {
    await _printService.setPaperSize(_paperSize);
    await _printService.setAutoPrint(_autoPrint);
    await _printService.setCopies(_copies);
    await _thermalService.saveConfig(
      ThermalPrinterConfig(
        enabled: _thermalEnabled,
        host: _hostController.text.trim(),
        port: int.tryParse(_portController.text.trim()) ?? 9100,
        autoOpenDrawer: _autoDrawer,
        lineWidth: _paperSize == PaperSize.thermal58 ? 32 : 48,
      ),
    );
    if (mounted) {
      Navigator.pop(context, true);
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Print settings saved'),
          backgroundColor: AppTheme.success,
        ),
      );
    }
  }

  Future<void> _testThermal({required bool drawerOnly}) async {
    setState(() => _isTestingThermal = true);
    try {
      final cfg = ThermalPrinterConfig(
        enabled: true,
        host: _hostController.text.trim(),
        port: int.tryParse(_portController.text.trim()) ?? 9100,
        autoOpenDrawer: _autoDrawer,
        lineWidth: _paperSize == PaperSize.thermal58 ? 32 : 48,
      );
      if (drawerOnly) {
        await _thermalService.openCashDrawer(overrideConfig: cfg);
      } else {
        await _thermalService.printTestSlip(overrideConfig: cfg);
      }
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(drawerOnly ? 'Cash drawer pulse sent!' : 'Test receipt printed!'),
            backgroundColor: AppTheme.success,
          ),
        );
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Thermal printer error: $e'), backgroundColor: AppTheme.error),
        );
      }
    } finally {
      if (mounted) setState(() => _isTestingThermal = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_isLoading) {
      return const Dialog(
        child: Padding(
          padding: EdgeInsets.all(24),
          child: CircularProgressIndicator(),
        ),
      );
    }

    return Dialog(
      backgroundColor: AppTheme.surface,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
      child: Container(
        width: 440,
        constraints: BoxConstraints(maxHeight: MediaQuery.of(context).size.height * 0.85),
        padding: const EdgeInsets.all(20),
        child: SingleChildScrollView(
          child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            // Header
            Row(
              children: [
                const Icon(Icons.print, color: AppTheme.primary, size: 24),
                const SizedBox(width: 12),
                const Text(
                  'Print Settings',
                  style: TextStyle(
                    fontSize: 18,
                    fontWeight: FontWeight.bold,
                    color: AppTheme.textPrimary,
                  ),
                ),
                const Spacer(),
                IconButton(
                  icon: const Icon(Icons.close, color: AppTheme.textSecondary),
                  onPressed: () => Navigator.pop(context, false),
                ),
              ],
            ),
            const SizedBox(height: 20),

            // Paper Size
            const Text(
              'Paper Size',
              style: TextStyle(
                fontSize: 13,
                fontWeight: FontWeight.w600,
                color: AppTheme.textSecondary,
              ),
            ),
            const SizedBox(height: 8),
            RadioGroup<PaperSize>(
              groupValue: _paperSize,
              onChanged: (v) {
                if (v != null) setState(() => _paperSize = v);
              },
              child: Column(
                children: PaperSize.values.map((size) => RadioListTile<PaperSize>(
                  title: Text(
                    _getPaperSizeLabel(size),
                    style: const TextStyle(color: AppTheme.textPrimary, fontSize: 14),
                  ),
                  subtitle: Text(
                    _getPaperSizeDescription(size),
                    style: const TextStyle(color: AppTheme.textMuted, fontSize: 12),
                  ),
                  value: size,
                  activeColor: AppTheme.primary,
                  contentPadding: EdgeInsets.zero,
                  dense: true,
                )).toList(),
              ),
            ),

            const SizedBox(height: 16),

            // Copies
            const Text(
              'Number of Copies',
              style: TextStyle(
                fontSize: 13,
                fontWeight: FontWeight.w600,
                color: AppTheme.textSecondary,
              ),
            ),
            const SizedBox(height: 8),
            Row(
              children: [
                _buildCopiesButton(Icons.remove, () {
                  if (_copies > 1) setState(() => _copies--);
                }),
                Container(
                  width: 60,
                  alignment: Alignment.center,
                  child: Text(
                    '$_copies',
                    style: const TextStyle(
                      fontSize: 18,
                      fontWeight: FontWeight.bold,
                      color: AppTheme.textPrimary,
                    ),
                  ),
                ),
                _buildCopiesButton(Icons.add, () {
                  if (_copies < 5) setState(() => _copies++);
                }),
              ],
            ),

            const SizedBox(height: 16),

            // Auto-print
            SwitchListTile(
              title: const Text(
                'Auto-print after sale',
                style: TextStyle(color: AppTheme.textPrimary, fontSize: 14),
              ),
              subtitle: const Text(
                'Automatically open print dialog after each sale',
                style: TextStyle(color: AppTheme.textMuted, fontSize: 12),
              ),
              value: _autoPrint,
              onChanged: (v) => setState(() => _autoPrint = v),
              activeThumbColor: AppTheme.primary,
              contentPadding: EdgeInsets.zero,
            ),

            if (!kIsWeb) ...[
              const Divider(color: AppTheme.border, height: 24),
              const Text(
                'Direct Network Thermal Printer (ESC/POS)',
                style: TextStyle(
                  fontSize: 13,
                  fontWeight: FontWeight.w600,
                  color: AppTheme.textSecondary,
                ),
              ),
              SwitchListTile(
                title: const Text(
                  'Enable Direct ESC/POS Printing',
                  style: TextStyle(color: AppTheme.textPrimary, fontSize: 14),
                ),
                subtitle: const Text(
                  'Send raw ESC/POS bytes directly to TCP port 9100',
                  style: TextStyle(color: AppTheme.textMuted, fontSize: 12),
                ),
                value: _thermalEnabled,
                onChanged: (v) => setState(() => _thermalEnabled = v),
                activeThumbColor: AppTheme.primary,
                contentPadding: EdgeInsets.zero,
              ),
              if (_thermalEnabled) ...[
                const SizedBox(height: 8),
                Row(
                  children: [
                    Expanded(
                      flex: 3,
                      child: TextField(
                        controller: _hostController,
                        style: const TextStyle(color: AppTheme.textPrimary, fontSize: 13),
                        decoration: const InputDecoration(
                          labelText: 'Printer IP (e.g. 192.168.1.200)',
                          isDense: true,
                          border: OutlineInputBorder(),
                        ),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      flex: 1,
                      child: TextField(
                        controller: _portController,
                        keyboardType: TextInputType.number,
                        style: const TextStyle(color: AppTheme.textPrimary, fontSize: 13),
                        decoration: const InputDecoration(
                          labelText: 'Port',
                          isDense: true,
                          border: OutlineInputBorder(),
                        ),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 6),
                SwitchListTile(
                  title: const Text(
                    'Auto-open Cash Drawer on Cash Sale',
                    style: TextStyle(color: AppTheme.textPrimary, fontSize: 13),
                  ),
                  value: _autoDrawer,
                  onChanged: (v) => setState(() => _autoDrawer = v),
                  activeThumbColor: AppTheme.primary,
                  contentPadding: EdgeInsets.zero,
                ),
                Row(
                  children: [
                    Expanded(
                      child: OutlinedButton.icon(
                        onPressed: _isTestingThermal ? null : () => _testThermal(drawerOnly: false),
                        icon: const Icon(Icons.print_outlined, size: 16),
                        label: const Text('Test Print', style: TextStyle(fontSize: 12)),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: OutlinedButton.icon(
                        onPressed: _isTestingThermal ? null : () => _testThermal(drawerOnly: true),
                        icon: const Icon(Icons.point_of_sale, size: 16),
                        label: const Text('Kick Drawer', style: TextStyle(fontSize: 12)),
                      ),
                    ),
                  ],
                ),
              ],
            ],

            const SizedBox(height: 20),

            // Save button
            SizedBox(
              width: double.infinity,
              child: ElevatedButton(
                onPressed: _saveSettings,
                style: ElevatedButton.styleFrom(
                  backgroundColor: AppTheme.primary,
                  foregroundColor: Colors.white,
                  padding: const EdgeInsets.symmetric(vertical: 14),
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(8),
                  ),
                ),
                child: const Text(
                  'Save Settings',
                  style: TextStyle(fontSize: 14, fontWeight: FontWeight.w600),
                ),
              ),
            ),
          ],
        ),
        ),
      ),
    );
  }

  Widget _buildCopiesButton(IconData icon, VoidCallback onTap) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(8),
      child: Container(
        width: 40,
        height: 40,
        decoration: BoxDecoration(
          color: AppTheme.surfaceLight,
          borderRadius: BorderRadius.circular(8),
          border: Border.all(color: AppTheme.border),
        ),
        child: Icon(icon, color: AppTheme.textPrimary, size: 20),
      ),
    );
  }

  String _getPaperSizeLabel(PaperSize size) {
    switch (size) {
      case PaperSize.regular:
        return 'Regular (A4 / Letter)';
      case PaperSize.thermal80:
        return 'Thermal 80mm';
      case PaperSize.thermal58:
        return 'Thermal 58mm';
    }
  }

  String _getPaperSizeDescription(PaperSize size) {
    switch (size) {
      case PaperSize.regular:
        return 'Standard office printer';
      case PaperSize.thermal80:
        return 'Common POS thermal printer (e.g. Epson TM-T20)';
      case PaperSize.thermal58:
        return 'Compact POS thermal printer';
    }
  }
}
