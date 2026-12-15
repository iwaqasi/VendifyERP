/// Web stub for Customer Facing Display (CFD) WebSocket server.
class CfdServerService {
  static final CfdServerService instance = CfdServerService._();
  CfdServerService._();

  bool get isRunning => false;
  int get port => 8765;
  int get connectedClients => 0;

  Future<bool> start({int port = 8765, String businessName = 'Vendify POS'}) async => false;
  Future<void> stop() async {}
  void broadcastCart(Map<String, dynamic> payload) {}
}
