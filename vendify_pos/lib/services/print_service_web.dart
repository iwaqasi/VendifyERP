// ignore_for_file: avoid_web_libraries_in_flutter, deprecated_member_use
import 'dart:html' as html;

/// Prints receipt HTML using a hidden iframe so popup blockers never interfere
/// and no blank browser tab is left hanging after printing.
void openPrintWindow(String htmlContent) {
  final existing = html.document.getElementById('vendify-print-frame');
  existing?.remove();

  final iframe = html.IFrameElement()
    ..id = 'vendify-print-frame'
    ..style.position = 'fixed'
    ..style.right = '0'
    ..style.bottom = '0'
    ..style.width = '0'
    ..style.height = '0'
    ..style.border = '0'
    ..style.visibility = 'hidden';

  html.document.body?.append(iframe);

  final escaped = htmlContent
      .replaceAll('\\', '\\\\')
      .replaceAll("'", "\\'")
      .replaceAll('\n', '\\n')
      .replaceAll('\r', '\\r')
      .replaceAll('</script>', '<\\/script>');

  final jsCode = '''
    (function() {
      var frame = document.getElementById('vendify-print-frame');
      if (!frame || !frame.contentWindow) return;
      var doc = frame.contentWindow.document;
      doc.open();
      doc.write('$escaped');
      doc.close();
      var cleanup = function() {
        var el = document.getElementById('vendify-print-frame');
        if (el) el.remove();
      };
      frame.contentWindow.onafterprint = cleanup;
      setTimeout(function() {
        try {
          frame.contentWindow.focus();
          frame.contentWindow.print();
        } catch (e) {}
      }, 250);
      setTimeout(cleanup, 60000);
    })();
  ''';

  final script = html.ScriptElement()..text = jsCode;
  // ignore: undefined_prefixed_name
  html.document.head!.append(script);
  script.remove();
}

/// Opens the Web Share API dialog (mobile browsers) or does nothing on desktop.
Future<void> openShareDialog(String text, String title) async {
  try {
    await html.window.navigator.share({
      'text': text,
      'title': title,
    });
  } catch (_) {
    // Web Share API not available or user cancelled
  }
}
