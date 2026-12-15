import 'dart:io';

/// Sends raw ESC/POS byte commands directly to a network thermal printer (typically port 9100).
Future<void> sendRawEscPosBytes({
  required String host,
  required int port,
  required List<int> bytes,
  Duration timeout = const Duration(seconds: 4),
}) async {
  final socket = await Socket.connect(host, port, timeout: timeout);
  try {
    socket.add(bytes);
    await socket.flush();
  } finally {
    await socket.close();
  }
}
