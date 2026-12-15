import 'package:cupertino_ui/cupertino_ui.dart';
import 'package:material_ui/material_ui.dart';
import 'package:flutter_localizations/flutter_localizations.dart' hide GlobalMaterialLocalizations, GlobalCupertinoLocalizations;
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:vendify_pos/config/theme.dart';
import 'package:vendify_pos/config/api_config.dart';
import 'package:vendify_pos/providers/theme_provider.dart';
import 'package:vendify_pos/providers/locale_provider.dart';
import 'package:vendify_pos/screens/login/pin_screen.dart';
import 'package:vendify_pos/providers/api_provider.dart';
import 'package:vendify_pos/services/logger_service.dart';
import 'package:vendify_pos/config/navigation.dart';

void main() async {
  WidgetsFlutterBinding.ensureInitialized();

  // Setup crash logging and error handlers
  LoggerService().setupGlobalErrorHandlers();
  LoggerService().info('Application starting up', tag: 'INIT');

  final container = ProviderContainer();
  final apiService = container.read(apiProvider);
  
  // Only override the saved base URL when API_BASE_URL is explicitly supplied
  // via --dart-define; otherwise preserve any user-configured URL from Settings.
  final savedUrl = await apiService.loadBaseUrl();
  final effectiveBaseUrl = ApiConfig.hasEnvBaseUrl
      ? ApiConfig.baseUrl
      : (savedUrl != null && savedUrl.isNotEmpty ? savedUrl : ApiConfig.baseUrl);

  if (savedUrl != effectiveBaseUrl) {
    await apiService.saveBaseUrl(effectiveBaseUrl);
  }

  apiService.init(baseUrl: effectiveBaseUrl);
  await apiService.loadToken();

  runApp(
    UncontrolledProviderScope(
      container: container,
      child: const VendifyPosApp(),
    ),
  );
}

class VendifyPosApp extends ConsumerWidget {
  const VendifyPosApp({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final themeState = ref.watch(themeProvider);
    final localeState = ref.watch(localeProvider);

    return MaterialApp(
      navigatorKey: navigatorKey,
      title: 'Vendify',
      debugShowCheckedModeBanner: false,
      locale: localeState.locale,
      supportedLocales: const [
        Locale('en', 'US'),
        Locale('ar', 'SA'),
      ],
      localizationsDelegates: [
        GlobalMaterialLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
      ],
      theme: AppTheme.lightTheme,
      darkTheme: AppTheme.darkTheme,
      themeMode: themeState.flutterThemeMode,
      home: const PinScreen(),
    );
  }
}
