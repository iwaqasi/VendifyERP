import 'package:vendify_pos/models/cart_item.dart';

/// Pure, testable POS cart total calculations shared across all vertical POS layouts.
class PosCartCalculations {
  static double subtotal(List<CartItem> items) =>
      items.fold(0.0, (sum, item) => sum + item.lineTotal);

  static double totalTax(List<CartItem> items) =>
      items.fold(0.0, (sum, item) => sum + item.lineTax);

  static double receiptDiscountAmount({
    required double subtotal,
    required double discount,
    required String discountType,
  }) =>
      discountType == 'percentage' ? subtotal * discount / 100 : discount;

  static double grandTotal({
    required List<CartItem> items,
    double receiptDiscount = 0,
    String receiptDiscountType = 'fixed',
    double rewardPointsDiscount = 0,
    double shippingCharges = 0,
  }) {
    final sub = subtotal(items);
    final tax = totalTax(items);
    final disc = receiptDiscountAmount(
      subtotal: sub,
      discount: receiptDiscount,
      discountType: receiptDiscountType,
    );
    return (sub + tax - disc - rewardPointsDiscount + shippingCharges)
        .clamp(0.0, double.infinity)
        .toDouble();
  }

  static double totalQuantity(List<CartItem> items) =>
      items.fold(0.0, (sum, item) => sum + item.quantity);
}
