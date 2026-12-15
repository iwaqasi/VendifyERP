import 'dart:convert';
import 'dart:io';

/// Local HTTP + WebSocket Customer Facing Display (CFD) server for Vendify POS.
///
/// Open `http://<pos-lan-ip>:8765/` on any tablet or secondary display to show
/// live cart items, discounts, tax, and grand total in real time.
class CfdServerService {
  static final CfdServerService instance = CfdServerService._();
  CfdServerService._();

  HttpServer? _server;
  final Set<WebSocket> _clients = {};
  String _businessName = 'Vendify POS';
  String _lastPayloadJson = jsonEncode({
    'items': [],
    'subtotal': 0.0,
    'tax': 0.0,
    'discount': 0.0,
    'grand_total': 0.0,
    'currency': 'KD',
  });

  bool get isRunning => _server != null;
  int get port => _server?.port ?? 8765;
  int get connectedClients => _clients.length;

  Future<bool> start({int port = 8765, String businessName = 'Vendify POS'}) async {
    _businessName = businessName;
    if (_server != null) return true;
    try {
      _server = await HttpServer.bind(InternetAddress.anyIPv4, port);
      _server!.listen((HttpRequest request) async {
        if (request.uri.path == '/ws' && WebSocketTransformer.isUpgradeRequest(request)) {
          final socket = await WebSocketTransformer.upgrade(request);
          _clients.add(socket);
          socket.add(_lastPayloadJson);
          socket.listen(
            (_) {},
            onDone: () => _clients.remove(socket),
            onError: (_) => _clients.remove(socket),
          );
        } else {
          request.response
            ..headers.contentType = ContentType.html
            ..write(_buildCfdHtml(_businessName));
          await request.response.close();
        }
      });
      return true;
    } catch (_) {
      return false;
    }
  }

  Future<void> stop() async {
    for (final c in _clients.toList()) {
      await c.close();
    }
    _clients.clear();
    await _server?.close(force: true);
    _server = null;
  }

  void broadcastCart(Map<String, dynamic> payload) {
    _lastPayloadJson = jsonEncode(payload);
    for (final client in _clients.toList()) {
      try {
        client.add(_lastPayloadJson);
      } catch (_) {
        _clients.remove(client);
      }
    }
  }

  String _buildCfdHtml(String title) => '''
<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>$title — Customer Display</title>
  <style>
    body { margin:0; font-family: system-ui, sans-serif; background:#0f172a; color:#f8fafc; display:flex; flex-direction:column; height:100vh; }
    header { padding:20px 28px; background:#1e293b; border-bottom:1px solid #334155; display:flex; justify-content:space-between; align-items:center; }
    h1 { margin:0; font-size:24px; color:#38bdf8; }
    main { flex:1; overflow:auto; padding:24px 28px; }
    .row { display:flex; justify-content:space-between; padding:12px 0; border-bottom:1px solid #1e293b; font-size:20px; }
    footer { padding:20px 28px; background:#1e293b; border-top:2px solid #38bdf8; }
    .total { display:flex; justify-content:space-between; font-size:34px; font-weight:700; color:#4ade80; }
    .sub { display:flex; justify-content:space-between; font-size:18px; color:#94a3b8; margin-bottom:6px; }
  </style>
</head>
<body>
  <header><h1>$title</h1><span id="status">Connecting...</span></header>
  <main id="items"><p style="color:#64748b;font-size:22px;">Welcome! Ready for next customer.</p></main>
  <footer>
    <div class="sub"><span>Subtotal</span><span id="subtotal">0.000</span></div>
    <div class="sub"><span>Discount</span><span id="discount">0.000</span></div>
    <div class="total"><span>TOTAL</span><span id="total">0.000</span></div>
  </footer>
  <script>
    function connect() {
      var proto = location.protocol === 'https:' ? 'wss://' : 'ws://';
      var ws = new WebSocket(proto + location.host + '/ws');
      ws.onopen = function() { document.getElementById('status').textContent = 'Live'; };
      ws.onclose = function() { document.getElementById('status').textContent = 'Reconnecting...'; setTimeout(connect, 2000); };
      ws.onmessage = function(ev) {
        var d = JSON.parse(ev.data);
        var cur = d.currency || 'KD';
        var el = document.getElementById('items');
        if (!d.items || !d.items.length) {
          el.innerHTML = '<p style="color:#64748b;font-size:22px;">Welcome! Ready for next customer.</p>';
        } else {
          el.innerHTML = d.items.map(function(i) {
            return '<div class="row"><span>' + i.quantity + ' x ' + i.name + '</span><span>' + cur + ' ' + Number(i.line_total).toFixed(3) + '</span></div>';
          }).join('');
        }
        document.getElementById('subtotal').textContent = cur + ' ' + Number(d.subtotal || 0).toFixed(3);
        document.getElementById('discount').textContent = '-' + cur + ' ' + Number(d.discount || 0).toFixed(3);
        document.getElementById('total').textContent = cur + ' ' + Number(d.grand_total || 0).toFixed(3);
      };
    }
    connect();
  </script>
</body>
</html>
''';
}
