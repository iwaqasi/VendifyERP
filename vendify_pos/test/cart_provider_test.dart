import 'package:flutter_test/flutter_test.dart';
import 'package:vendify_pos/models/cart_item.dart';
import 'package:vendify_pos/providers/cart_provider.dart';
import 'package:vendify_pos/screens/pos/widgets/pos_cart_calculations.dart';

void main() {
  group('CartItem calculations', () {
    test('calculates line total and tax with fixed discount', () {
      final item = CartItem(
        productId: 1,
        variationId: 10,
        productName: 'Espresso',
        unitPrice: 10.0,
        quantity: 3,
        discount: 5.0,
        taxRate: 10.0,
      );

      expect(item.discountAmount, 5.0);
      expect(item.lineTotal, 25.0);
      expect(item.lineTax, 2.5);
      expect(item.lineTotalIncTax, 27.5);
    });

    test('percentage discount takes precedence over fixed discount', () {
      final item = CartItem(
        productId: 1,
        variationId: 10,
        productName: 'Latte',
        unitPrice: 20.0,
        quantity: 2,
        discount: 1.0,
        discountPercent: 25.0,
        taxRate: 5.0,
      );

      expect(item.discountAmount, 10.0);
      expect(item.lineTotal, 30.0);
      expect(item.lineTax, 1.5);
      expect(item.lineTotalIncTax, 31.5);
    });

    test('toJson matches backend SellController payload contract', () {
      final item = CartItem(
        productId: 7,
        variationId: 70,
        productName: 'Haircut',
        unitPrice: 15.0,
        quantity: 1,
        discount: 2.0,
        taxId: 3,
        serviceStaffId: 9,
      );

      expect(item.toJson(), {
        'product_id': 7,
        'variation_id': 70,
        'quantity': 1.0,
        'unit_price': 15.0,
        'discount': 2.0,
        'tax_id': 3,
        'service_staff_id': 9,
      });
    });
  });

  group('CartNotifier state management', () {
    late CartNotifier notifier;

    setUp(() {
      notifier = CartNotifier();
      notifier.setLocation(4, 'Salmiya Branch');
    });

    test('adds items, merges duplicates, and enforces stock ceiling', () {
      final item = CartItem(
        productId: 1,
        variationId: 101,
        productName: 'Shampoo',
        unitPrice: 12.0,
        enableStock: true,
        qtyAvailable: 2,
      );

      notifier.addItem(item);
      notifier.addItem(item);
      notifier.addItem(item); // Exceeds qtyAvailable (2) — must be ignored.

      expect(notifier.state.itemCount, 1);
      expect(notifier.state.items.first.quantity, 2.0);
      expect(notifier.state.subtotal, 24.0);
    });

    test('updateQuantity removes item when quantity <= 0', () {
      notifier.addItem(CartItem(
        productId: 1,
        variationId: 101,
        productName: 'Gel',
        unitPrice: 8.0,
      ));

      notifier.updateQuantity(101, 3);
      expect(notifier.state.items.first.quantity, 3.0);

      notifier.updateQuantity(101, 0);
      expect(notifier.state.isEmpty, isTrue);
    });

    test('updateItemPrice only modifies flexible-price items', () {
      notifier.addItem(CartItem(
        productId: 1,
        variationId: 201,
        productName: 'Fixed Service',
        unitPrice: 50.0,
        isFlexiblePrice: false,
      ));
      notifier.addItem(CartItem(
        productId: 2,
        variationId: 202,
        productName: 'Custom Service',
        unitPrice: 50.0,
        isFlexiblePrice: true,
      ));

      notifier.updateItemPrice(201, 99.0);
      notifier.updateItemPrice(202, 75.0);

      expect(notifier.state.items[0].unitPrice, 50.0);
      expect(notifier.state.items[1].unitPrice, 75.0);
    });

    test('computes order-level fixed/percentage discounts and shipping', () {
      notifier.addItem(CartItem(
        productId: 1,
        variationId: 301,
        productName: 'Item A',
        unitPrice: 100.0,
        quantity: 2,
        taxRate: 10.0,
      ));

      notifier.setDiscount(10.0, 'percentage'); // 10% of 200 = 20
      notifier.setShipping(5.0);

      expect(notifier.state.subtotal, 200.0);
      expect(notifier.state.totalTax, 20.0);
      expect(notifier.state.totalDiscount, 20.0);
      expect(notifier.state.grandTotal, 205.0);

      notifier.setDiscount(15.0, 'fixed');
      expect(notifier.state.totalDiscount, 15.0);
      expect(notifier.state.grandTotal, 210.0);
    });

    test('clear resets cart items and discounts while preserving location', () {
      notifier.addItem(CartItem(
        productId: 1,
        variationId: 401,
        productName: 'Item B',
        unitPrice: 25.0,
      ));
      notifier.setContact(99, 'Ali');
      notifier.setDiscount(5.0, 'fixed');
      notifier.setShipping(2.0);

      notifier.clear();

      expect(notifier.state.isEmpty, isTrue);
      expect(notifier.state.contactId, isNull);
      expect(notifier.state.orderDiscount, 0.0);
      expect(notifier.state.shippingCharges, 0.0);
      expect(notifier.state.locationId, 4);
      expect(notifier.state.locationName, 'Salmiya Branch');
    });
  });

  group('PosCartCalculations shared engine', () {
    test('clamps grandTotal to zero when discounts exceed subtotal', () {
      final items = [
        CartItem(
          productId: 1,
          variationId: 1,
          productName: 'Water',
          unitPrice: 5.0,
          quantity: 1,
        ),
      ];

      expect(
        PosCartCalculations.grandTotal(
          items: items,
          receiptDiscount: 20.0,
          receiptDiscountType: 'fixed',
        ),
        0.0,
      );
    });

    test('computes subtotal, tax, reward points discount, and total quantity', () {
      final items = [
        CartItem(
          productId: 1,
          variationId: 1,
          productName: 'A',
          unitPrice: 50.0,
          quantity: 2,
          taxRate: 10.0,
        ),
        CartItem(
          productId: 2,
          variationId: 2,
          productName: 'B',
          unitPrice: 25.0,
          quantity: 1,
          taxRate: 0.0,
        ),
      ];

      expect(PosCartCalculations.subtotal(items), 125.0);
      expect(PosCartCalculations.totalTax(items), 10.0);
      expect(PosCartCalculations.totalQuantity(items), 3.0);
      expect(
        PosCartCalculations.grandTotal(
          items: items,
          receiptDiscount: 10.0,
          receiptDiscountType: 'percentage', // 12.5
          rewardPointsDiscount: 2.5,
        ),
        120.0,
      );
    });
  });
}
