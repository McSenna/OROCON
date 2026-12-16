import com.facebook.react.modules.network.ReactCookieJarContainer;
import okhttp3.*;
import java.net.*;
import java.io.*;
import java.util.concurrent.TimeUnit;
import java.util.regex.*;

/** Actual cookie stack and actual isolated PHP auth. Secrets arrive on stdin. */
public final class NativePhpSessionRegression {
  private static int checks;
  private static void check(boolean value, String name) {
    if (!value) throw new AssertionError(name);
    checks++; System.out.println("PASS " + name);
  }
  private static OkHttpClient client;
  private static String base;
  private record Reply(int status, String body) {}
  private static Reply request(String route, String body, String csrf) throws Exception {
    Request.Builder b = new Request.Builder().url(base + route).header("Accept", "application/json");
    if (csrf != null) b.header("X-CSRF-Token", csrf);
    if (body != null) b.post(RequestBody.create(MediaType.get("application/json"), body));
    try (Response r = client.newCall(b.build()).execute()) {
      String raw = r.body().string();if (raw.length() > 1048576) throw new AssertionError("RESPONSE_BOUND");
      return new Reply(r.code(), raw);
    }
  }
  private static String csrf() throws Exception {
    Reply proof = request("/csrf-token", null, null);
    Matcher m = Pattern.compile("\"csrf_token\"\\s*:\\s*\"([a-f0-9]{64})\"").matcher(proof.body());
    if (proof.status() != 200 || !m.find()) throw new AssertionError("NORMAL_CSRF_REQUIRED");
    return m.group(1);
  }
  public static void main(String[] args) throws Exception {
    BufferedReader input = new BufferedReader(new InputStreamReader(System.in, java.nio.charset.StandardCharsets.UTF_8));
    base = input.readLine();String invalid = input.readLine();String valid = input.readLine();
    if (!"http://127.0.0.1:33939/api/index.php".equals(base) || !valid.contains("resident@fixture.invalid")) throw new AssertionError("LOCAL_FICTIONAL_ONLY");
    CookieManager manager = new CookieManager(null, CookiePolicy.ACCEPT_ORIGINAL_SERVER);
    ReactCookieJarContainer container = new ReactCookieJarContainer();container.setCookieJar(new JavaNetCookieJar(manager));
    client = new OkHttpClient.Builder().cookieJar(container).followRedirects(false).callTimeout(8, TimeUnit.SECONDS).build();
    boolean loggedIn = false;
    try {
      check(request("/me", null, null).status() == 401, "PHP_ANONYMOUS_SESSION_DENIED");
      check(request("/login", valid, "0".repeat(64)).status() == 403, "PHP_FORGED_CSRF_DENIED");
      Reply denied = request("/login", invalid, csrf());
      // Preserve the deployed legacy contract: invalid credentials use HTTP200
      // with success:false. The mobile client already checks that envelope.
      check(denied.status() == 200 && Pattern.compile("\"success\"\\s*:\\s*false").matcher(denied.body()).find() &&
        request("/me", null, null).status() == 401, "PHP_INVALID_CREDENTIALS_REJECTED_WITHOUT_SESSION");
      Reply login = request("/login", valid, csrf());
      check(login.status() == 200 && Pattern.compile("\"role\"\\s*:\\s*\"resident\"").matcher(login.body()).find(), "PHP_REAL_FICTIONAL_RESIDENT_LOGIN");
      loggedIn = true;
      check(request("/me", null, null).status() == 200, "PHP_AUTHENTICATED_REQUEST_WITH_NATIVE_COOKIE");
      client = client.newBuilder().cookieJar(container).build();
      check(request("/me", null, null).status() == 200, "PHP_NATIVE_CLIENT_RECREATION_RETAINS_SESSION");
      check(request("/notifications/my", null, null).status() == 200, "PHP_PROTECTED_RESIDENT_NOTIFICATION_READ");
      check(manager.getCookieStore().getCookies().stream().anyMatch(HttpCookie::isHttpOnly), "PHP_HTTPONLY_SESSION_COOKIE_RETAINED");
      check(request("/logout", "{}", csrf()).status() == 200, "PHP_NORMAL_CSRF_LOGOUT");
      loggedIn = false;
      check(request("/me", null, null).status() == 401, "PHP_POST_LOGOUT_SESSION_DENIED");
    } finally {
      if (loggedIn) request("/logout", "{}", csrf());
      valid = null;invalid = null;client.connectionPool().evictAll();client.dispatcher().executorService().shutdown();
    }
    System.out.println("NATIVE_PHP_SESSION_PASS checks=" + checks);
  }
}
