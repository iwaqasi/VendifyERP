/// Web stub for raw TCP thermal printer socket transport.
Future<void> sendRawEscPosBytes({
  required String host,
  required int port,
  required List<int> bytes,
  Duration timeout = const Duration(seconds: 4),
}) async {
  throw UnsupportedError(
    'Direct TCP ESC/POS printing is available on Windows, Android, iOS, and macOS. '
    'Browser POS uses the built-in iframe print dialog.',
  );
}
