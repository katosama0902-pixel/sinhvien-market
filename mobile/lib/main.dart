import 'package:material_ui/material_ui.dart';

import 'api/api_client.dart';
import 'api/models.dart';
import 'config.dart';
import 'screens/chat_screen.dart';
import 'screens/home_screen.dart';
import 'screens/inbox_screens.dart';
import 'screens/login_screen.dart';
import 'screens/me_screen.dart';
import 'screens/nearby_screen.dart';
import 'screens/orders_screen.dart';
import 'screens/product_screen.dart';
import 'screens/search_screen.dart';
import 'screens/sell_screens.dart';
import 'state/session.dart';
import 'ui/theme.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await AppConfig.load();
  await ApiClient.instance.restore();
  runApp(const SinhVienMarketApp());
  Session.instance.restore();
}

class SinhVienMarketApp extends StatelessWidget {
  const SinhVienMarketApp({super.key});

  @override
  Widget build(BuildContext context) => MaterialApp(
        title: 'SinhVienMarket',
        debugShowCheckedModeBanner: false,
        theme: buildTheme(),
        onGenerateRoute: onGenerateRoute,
      );
}

/// Named routes. Deep links `svmarket://app/product/12` arrive as `/product/12`; website
/// paths (`/products/12`) are accepted too so a shared web link maps to the same screen.
Route<dynamic>? onGenerateRoute(RouteSettings settings) {
  final uri = Uri.tryParse(settings.name ?? '/') ?? Uri(path: '/');
  final parts = uri.pathSegments;
  Widget page;
  if (parts.length == 2 && (parts[0] == 'product' || parts[0] == 'products') && int.tryParse(parts[1]) != null) {
    page = ProductScreen(productId: int.parse(parts[1]));
  } else {
    page = switch (uri.path) {
      '/search' => SearchScreen(category: settings.arguments is Category ? settings.arguments as Category : null),
      '/login' => const LoginScreen(),
      '/chats' || '/chat' => const ChatListScreen(),
      '/orders' || '/transactions' => OrdersScreen(selling: settings.arguments == true),
      '/notices' || '/residence' => const NoticesScreen(),
      '/my-listings' => const MyListingsScreen(),
      '/settings' => const SettingsScreen(),
      '/nearby' => const AppShell(initialTab: 1),
      _ => const AppShell(),
    };
  }
  return MaterialPageRoute(builder: (_) => page, settings: settings);
}

/// Bottom navigation: Trang chủ · Gần tôi · Đăng bán · Thông báo · Tôi.
class AppShell extends StatefulWidget {
  const AppShell({super.key, this.initialTab = 0});

  final int initialTab;

  @override
  State<AppShell> createState() => _AppShellState();
}

class _AppShellState extends State<AppShell> {
  late int _tab = widget.initialTab;
  final Set<int> _opened = {};

  static const _pages = <Widget>[HomeScreen(), NearbyScreen(), SellScreen(), NotificationsScreen(), MeScreen()];

  @override
  Widget build(BuildContext context) {
    _opened.add(_tab);
    return ListenableBuilder(
      listenable: Session.instance,
      builder: (context, _) => Scaffold(
        // Tabs are built on first visit and then kept alive (map, scroll position, forms).
        body: IndexedStack(
          index: _tab,
          children: [for (var i = 0; i < _pages.length; i++) _opened.contains(i) ? _pages[i] : const SizedBox.shrink()],
        ),
        bottomNavigationBar: NavigationBar(
          selectedIndex: _tab,
          height: 64,
          onDestinationSelected: (i) => setState(() => _tab = i),
          destinations: const [
            NavigationDestination(icon: Icon(Icons.home_outlined), selectedIcon: Icon(Icons.home), label: 'Trang chủ'),
            NavigationDestination(icon: Icon(Icons.map_outlined), selectedIcon: Icon(Icons.map), label: 'Gần tôi'),
            NavigationDestination(
              icon: Icon(Icons.add_box_outlined, color: Brand.price),
              selectedIcon: Icon(Icons.add_box, color: Brand.price),
              label: 'Đăng bán',
            ),
            NavigationDestination(icon: Icon(Icons.notifications_none), selectedIcon: Icon(Icons.notifications), label: 'Thông báo'),
            NavigationDestination(icon: Icon(Icons.person_outline), selectedIcon: Icon(Icons.person), label: 'Tôi'),
          ],
        ),
      ),
    );
  }
}
