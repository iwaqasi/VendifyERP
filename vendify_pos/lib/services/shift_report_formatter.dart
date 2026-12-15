/// Formats printable 80mm/58mm X-Out (mid-shift) and Z-Out (close-shift) slips.
class ShiftReportFormatter {
  static String formatShiftSlip({
    required String reportType, // 'X-OUT REPORT' or 'Z-OUT REPORT'
    required String businessName,
    required String cashierName,
    required String openedAt,
    String? closedAt,
    required double openingFloat,
    required double cashSales,
    required double cardSales,
    required double otherSales,
    required double refunds,
    required double expectedCash,
    double? countedCash,
    String currency = 'KD',
  }) {
    final totalSales = cashSales + cardSales + otherSales;
    final variance = countedCash != null ? (countedCash - expectedCash) : null;
    final buf = StringBuffer()
      ..writeln(businessName)
      ..writeln(reportType)
      ..writeln('Cashier:  $cashierName')
      ..writeln('Opened:   $openedAt');
    if (closedAt != null) {
      buf.writeln('Closed:   $closedAt');
    }
    buf
      ..writeln('--------------------------------')
      ..writeln('Opening Float:  $currency ${openingFloat.toStringAsFixed(3)}')
      ..writeln('Cash Sales:     $currency ${cashSales.toStringAsFixed(3)}')
      ..writeln('Card Sales:     $currency ${cardSales.toStringAsFixed(3)}')
      ..writeln('Other Sales:    $currency ${otherSales.toStringAsFixed(3)}')
      ..writeln('Refunds:       -$currency ${refunds.toStringAsFixed(3)}')
      ..writeln('================================')
      ..writeln('Total Sales:    $currency ${totalSales.toStringAsFixed(3)}')
      ..writeln('Expected Cash:  $currency ${expectedCash.toStringAsFixed(3)}');
    if (countedCash != null) {
      buf.writeln('Counted Cash:   $currency ${countedCash.toStringAsFixed(3)}');
      buf.writeln('Variance:       $currency ${variance!.toStringAsFixed(3)}');
    }
    buf.writeln('--------------------------------');
    return buf.toString();
  }
}
