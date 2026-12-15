import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:vendify_pos/config/api_config.dart';

class UpdateInfo {
  final String currentVersion;
  final int currentBuild;
  final String latestVersion;
  final int latestBuild;
  final String releaseNotes;
  final String releaseDate;
  final String downloadUrl;

  const UpdateInfo({
    required this.currentVersion,
    required this.currentBuild,
    required this.latestVersion,
    required this.latestBuild,
    required this.releaseNotes,
    required this.releaseDate,
    required this.downloadUrl,
  });

  bool get hasUpdate => latestBuild > currentBuild;
}

/// Checks `<serverOrigin>/version.json` for newer Vendify POS releases.
class UpdateService {
  final Dio _dio;

  UpdateService({Dio? dio})
      : _dio = dio ??
            Dio(BaseOptions(
              connectTimeout: const Duration(seconds: 8),
              receiveTimeout: const Duration(seconds: 8),
            ));

  /// Derives `https://host/version.json` from an API base URL like `https://host/api`.
  static String resolveVersionUrl(String apiBaseUrl) {
    final trimmed = apiBaseUrl.trim().replaceAll(RegExp(r'/+$'), '');
    final root = trimmed.endsWith('/api')
        ? trimmed.substring(0, trimmed.length - 4)
        : trimmed;
    return '$root/version.json';
  }

  /// Selects the appropriate platform installer URL from the manifest.
  static String selectDownloadUrl(Map<String, dynamic> manifest) {
    if (kIsWeb) {
      return manifest['web_url']?.toString() ?? '';
    }
    switch (defaultTargetPlatform) {
      case TargetPlatform.windows:
        return manifest['windows_url']?.toString() ??
            manifest['apk_url']?.toString() ??
            '';
      case TargetPlatform.android:
        return manifest['apk_url']?.toString() ?? '';
      default:
        return manifest['web_url']?.toString() ?? '';
    }
  }

  Future<UpdateInfo> checkForUpdate({String? apiBaseUrl}) async {
    final base = apiBaseUrl ?? ApiConfig.baseUrl;
    final url = resolveVersionUrl(base);

    final response = await _dio.get(url);
    final data = response.data is Map<String, dynamic>
        ? response.data as Map<String, dynamic>
        : Map<String, dynamic>.from(response.data as Map);

    final latestVersion = data['version']?.toString() ?? ApiConfig.appVersion;
    final latestBuild = int.tryParse(data['build_number']?.toString() ?? '') ?? 0;
    final currentBuild = int.tryParse(ApiConfig.appBuild) ?? 0;

    return UpdateInfo(
      currentVersion: ApiConfig.appVersion,
      currentBuild: currentBuild,
      latestVersion: latestVersion,
      latestBuild: latestBuild,
      releaseNotes: data['release_notes']?.toString() ?? '',
      releaseDate: data['release_date']?.toString() ?? '',
      downloadUrl: selectDownloadUrl(data),
    );
  }
}
