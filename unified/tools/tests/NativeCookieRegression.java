import com.facebook.react.modules.network.ReactCookieJarContainer;
import okhttp3.*;
import java.net.*;
import java.util.*;
import java.util.concurrent.TimeUnit;
import com.sun.net.httpserver.HttpServer;

/** Executes the actual Android dependency classes on a JVM, not an Axios mock.
 * The server is fictional loopback protocol testing, not production acceptance.
 */
public final class NativeCookieRegression {
  private static int checks;
  private static void check(boolean value, String name) {
    if (!value) throw new AssertionError(name);
    checks++; System.out.println("PASS " + name);
  }
  public static void main(String[] args) throws Exception {
    CookieManager manager = new CookieManager(null, CookiePolicy.ACCEPT_ORIGINAL_SERVER);
    ReactCookieJarContainer container = new ReactCookieJarContainer();
    container.setCookieJar(new JavaNetCookieJar(manager));
    HttpUrl seed = HttpUrl.get("http://127.0.0.1/");
    HttpCookie cookie = new HttpCookie("fixture_session", "synthetic-only");
    cookie.setPath("/"); manager.getCookieStore().add(seed.uri(), cookie);
    if (args.length == 1 && args[0].equals("negative")) {
      try { container.loadForRequest(seed); }
      catch (NoClassDefFoundError expected) {
        check(expected.getMessage().equals("okhttp3/internal/Util"), "EXACT_V12_MISSING_UTIL_REPRODUCED");
        System.out.println("NATIVE_COOKIE_NEGATIVE_CONTROL_PASS"); return;
      }
      throw new AssertionError("V12_FAILURE_NOT_REPRODUCED");
    }
    check(container.loadForRequest(seed).size() == 1, "SEEDED_COOKIE_DECODE_THROUGH_REAL_REACT_CONTAINER");
    manager.getCookieStore().removeAll();
    check(container.loadForRequest(seed).isEmpty(), "EMPTY_COOKIE_JAR");
    if (args.length == 1 && args[0].equals("android-cookie-only")) {
      System.out.println("EXACT_ANDROID_ARTIFACT_COOKIE_DECODE_PASS_NOT_ANDROID_VM"); return;
    }
    final boolean[] active = {false};
    HttpServer server = HttpServer.create(new InetSocketAddress("127.0.0.1", 0), 0);
    server.createContext("/", ex -> {
      String path = ex.getRequestURI().getPath(); int code = 200;
      String requestCookie = ex.getRequestHeaders().getFirst("Cookie");
      boolean authenticated = active[0] && requestCookie != null && requestCookie.contains("fixture_session=synthetic-only");
      if (path.equals("/invalid")) code = 401;
      else if (path.equals("/login")) {
        active[0] = true;
        ex.getResponseHeaders().add("Set-Cookie", "fixture_session=synthetic-only; HttpOnly; SameSite=Lax; Path=/");
      } else if (path.equals("/me") && !authenticated) code = 401;
      else if (path.equals("/expire")) active[0] = false;
      else if (path.equals("/logout")) {
        active[0] = false;
        ex.getResponseHeaders().add("Set-Cookie", "fixture_session=; Max-Age=0; HttpOnly; Path=/");
      } else if (path.equals("/unavailable")) code = 503;
      byte[] body = "synthetic-loopback-only".getBytes(java.nio.charset.StandardCharsets.UTF_8);
      ex.sendResponseHeaders(code, body.length);
      try (var out = ex.getResponseBody()) {out.write(body);}
    });
    int port = server.getAddress().getPort();
    String base = "http://127.0.0.1:" + port;
    OkHttpClient client = new OkHttpClient.Builder().cookieJar(container)
      .callTimeout(3, TimeUnit.SECONDS).connectTimeout(2, TimeUnit.SECONDS).build();
    server.start();
    try {
      check(get(client, base + "/me") == 401, "ANONYMOUS_NATIVE_REQUEST_DENIED");
      check(get(client, base + "/invalid") == 401, "INVALID_LOGIN_RESPONSE_DOES_NOT_CRASH");
      check(get(client, base + "/login") == 200, "NATIVE_HTTP_LOGIN_SET_COOKIE");
      check(get(client, base + "/me") == 200, "AUTHENTICATED_NATIVE_COOKIE_REQUEST");
      OkHttpClient reopened = client.newBuilder().cookieJar(container).build();
      check(get(reopened, base + "/me") == 200, "SESSION_SURVIVES_CLIENT_RECREATION_IN_PROCESS");
      check(manager.getCookieStore().getCookies().stream().anyMatch(HttpCookie::isHttpOnly), "HTTPONLY_ATTRIBUTE_RETAINED");
      check(get(client, base + "/expire") == 200 && get(client, base + "/me") == 401, "SERVER_SESSION_EXPIRY_HANDLED");
      check(get(client, base + "/login") == 200 && get(client, base + "/logout") == 200 && get(client, base + "/me") == 401, "LOGOUT_INVALIDATES_SESSION");
      check(container.loadForRequest(HttpUrl.get(base)).isEmpty(), "LOGOUT_EXPIRED_COOKIE_REMOVED");
      check(get(client, base + "/unavailable") == 503, "SERVER_ERROR_RESPONSE_HANDLED");
    } finally {server.stop(0);}
    try {get(client, base + "/me"); throw new AssertionError("NETWORK_FAILURE_NOT_REPORTED");}
    catch (java.io.IOException expected) {check(true, "NETWORK_FAILURE_RETURNS_IOEXCEPTION_NOT_LINKAGE_CRASH");}
    client.connectionPool().evictAll();client.dispatcher().executorService().shutdown();
    System.out.println("NATIVE_COOKIE_REGRESSION_PASS checks=" + checks);
  }
  private static int get(OkHttpClient client, String url) throws java.io.IOException {
    try (Response response = client.newCall(new Request.Builder().url(url).build()).execute()) {
      response.body().string();return response.code();
    }
  }
}
