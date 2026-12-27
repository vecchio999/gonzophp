Gonzo PHP
=========

A small, explicit, filesystem-oriented PHP framework, built incrementally.
This is an early development version, not a complete application framework.

REQUIREMENTS

- PHP 8.0 or later (currently tested with PHP 8.2).
- Apache with mod_rewrite and .htaccess overrides enabled for the supplied
  Options, rewrite, and access-control directives.
- Other web servers require equivalent configuration; .htaccess is Apache-specific.

SETUP

Place the project contents in the site's document root. Include the hidden root
.htaccess file when copying or uploading the project.
For a local MAMP setup, select the project directory as the document root.

Open the site URL. The initial page displays Gonzo PHP and
Small framework. Plain PHP. The shared header loads Pico CSS from its CDN.
The homepage and a CSRF form example at /csrf are bundled, with shared views.
Other route examples in this guide illustrate conventions and are not included files.

BASE CSS: PICO CSS

The starter uses Pico CSS v2 as its base CSS framework. It is loaded directly
from the jsDelivr CDN in views/shared/header.php:

https://cdn.jsdelivr.net/npm/@picocss/pico@2/css/pico.min.css

Pico CSS provides the default styling for the example pages, including the
shared main container. No local CSS installation or build step is required.
The CDN stylesheet requires network access in the visitor's browser.

Pico CSS is a presentation choice for the starter, not a dependency of the PHP
framework. To customize, replace, or host the stylesheet locally, update the
stylesheet link in views/shared/header.php and adjust the views as needed.

Pico CSS website and documentation: https://picocss.com/

LAYOUT

index.php               Public entry point
.htaccess               Request forwarding and access protection
gonzophp/gonzo.php       GonzoPHP framework class
handlers/index.php      Initial application handler
views/                  Application templates
tests/                  Router tests; not needed in production
AGENTS.md               Instructions for AI coding assistants
README.txt              This guide

Keep application handlers and views separate from the gonzophp directory so
framework updates can preserve application code.

CURRENT BEHAVIOR

index.php creates GonzoPHP with default configuration and calls run().
run() resolves a handler from the URL path and executes it.
Apache forwards URLs that do not match an existing public file or directory to
index.php. Handler lookup then follows these examples:

/                 -> handlers/index.php
/contatti         -> handlers/contatti.php or handlers/contatti/index.php
/utenti/lista     -> handlers/utenti/lista.php or handlers/utenti/lista/index.php

The file takes precedence over the directory index. Query strings do not affect
selection and remain available in $_GET. Leading and trailing slashes are
trimmed; empty segments inside the path are rejected. Each segment is decoded
once and accepts only lowercase ASCII letters, digits, underscores, and hyphens.
The segment __item__ is reserved and returns 404, because on case-insensitive
filesystems it would match the __ITEM__ directory.
No .php suffix is needed in route URLs. Invalid or missing routes return HTTP
404 with Not Found. Resolved handler files must stay inside the handler root,
including when symbolic links are involved. A missing handler directory is a
configuration error and raises RuntimeException.

URLs currently assume deployment at the site root, not a subdirectory mount.
Permission callbacks are not implemented; use requireAccess() in handlers.

DYNAMIC ROUTES

A __ITEM__ directory matches a segment when no static directory matches.
On the final segment a static PHP file takes precedence over directories.
Once a static directory is chosen, the router never retries a dynamic branch
if a later segment or index.php is missing.

Example:
/utenti/davide/articoli/42/edit
-> handlers/utenti/__ITEM__/articoli/__ITEM__/edit.php

The handler receives the current framework instance as $app:

$username = $app->items()[0] ?? null; // davide
$articleId = $app->items()[1] ?? null; // 42

Indices start at zero and count only dynamic segments. Values are strings;
use $app->items()[0] ?? null to handle missing indices. Captures are cleared
on each run and remain empty
for failed requests. Dynamic values use the same character restrictions as
static segments: lowercase ASCII letters, digits, underscores, and hyphens.
items() returns the array by value; modifying the returned array does not change
the router state. With no captures it returns []. The singular item() method
has been removed.

HTTP METHODS

Unprefixed handler files handle GET only. Other methods use __METHOD__ prefixes:

utenti/index.php                       GET /utenti/
utenti/__POST__index.php               POST /utenti/
utenti/__ITEM__/__DELETE__index.php    DELETE /utenti/mario/
__POST__utenti.php                     POST /utenti

Supported method prefixes are __POST__, __PUT__, __PATCH__, __DELETE__,
__HEAD__, and __OPTIONS__. Other prefixes (including typos such as __POTS__)
are ignored and never included in Allow.
GET must use the unprefixed filename; __GET__ is not supported.
The router selects the route before selecting the HTTP method. A static file
family wins over directory indexes and dynamic branches even when only a POST
variant exists. Unsupported methods never fall back to another route or GET.
Missing routes return 404; existing routes without the requested method return
405 and an Allow header listing available methods. Captures remain empty on 405.
HEAD uses __HEAD__ when present, otherwise GET, with response output suppressed
through request shutdown (also if a handler exits). GET handlers should be safe
and read-only because HEAD may execute them. HEAD is included in Allow when GET
exists. The HEAD output buffer must not be removed by application code.
OPTIONS requires an explicit __OPTIONS__ file; there is no automatic CORS support.
No method override through query parameters, form fields, or headers is applied.
Apache may handle or reject some methods before they reach PHP.

HANDLER AUTHORIZATION

Routes are public unless their handler explicitly calls:

$app->requireAccess($condition);

Pass a boolean condition. True continues execution; false sends HTTP 403 with
Forbidden and terminates the script. Place the check before output and protected
operations. Omitting it leaves the route public. Login sessions and session startup are the application's responsibility.
Use authenticate() to verify configured user credentials. No extra permission files
are required.

VIEWS

Handler and view directory structures are independent. In a handler, call:

$app->render('index', [
    'title' => 'Gonzo PHP',
    'message' => 'Small framework. Plain PHP.',
]);

This outputs views/index.php from the configured views directory.
For views/pages/home/index.php, request 'pages/home/index' explicitly.
There is no index fallback or __ITEM__ matching. Names are relative without
.php; each segment accepts lowercase letters, digits, underscores, and hyphens.

Inside the template, read values through $data, not automatically created
variables. Escape values explicitly for the output context, for example:

<h1><?= $app->escape($data['title']) ?></h1>


Views receive the current framework instance as $app. escape(string $value)
returns escaped HTML without printing: it uses ENT_QUOTES | ENT_SUBSTITUTE
and UTF-8. Use it for HTML text and quoted attribute values. JavaScript, CSS,
and URLs require context-specific handling; escape() does not validate URLs.

render() outputs the page directly and returns no content string. Missing or inaccessible
views raise RuntimeException; invalid names raise InvalidArgumentException.
Resolved files must remain inside the views directory, including symlink targets.
These are application errors rather than routing 404 responses. Layouts and
view inheritance are not implemented.

SHARED HEADER AND FOOTER

The language configuration option defaults to 'en'. Override it at startup:
$app = new GonzoPHP(['language' => 'it']);

config(string $key): mixed reads a configuration value and returns null for an
unknown key. The shared header uses $app->config('language'), escaped with
escape(), for the HTML lang attribute. This declares the document language;
it does not translate page content or change the PHP locale.


Call render() once for the main view. Use ordinary includes for shared header
and footer; they inherit $app and $data. See HTML rendering below.

RESPONSE HELPERS

renderJson(mixed $data, int $status = 200) sends application/json and terminates
execution. Encoding uses JSON_THROW_ON_ERROR before response headers are changed;
invalid UTF-8, recursion, or unsupported values raise JsonException. Status codes
must be 200-599 except 204, 205, and 304, which cannot carry JSON content.
HEAD sends the same status and content type without a body.

redirect(string $url, int $status = 302) sends Location and terminates execution.
Allowed statuses are 301, 302, 303, 307, 308. Use 303 after POST to request a GET
on the destination. Pass an application-controlled destination; external URLs
are allowed, so do not use unvalidated user input. Empty destinations, whitespace,
and control characters are rejected. Encode spaces in URLs as %20.

Both helpers must be called before output, including buffered output. They raise
RuntimeException if headers have already been sent; they do not discard earlier
buffered content. Invalid arguments raise InvalidArgumentException.
These response helpers exit, while render() returns after emitting the page:
code after the call does not execute. No json() or renderHtml() aliases exist.

Examples:
$app->renderJson(['username' => $app->items()[0] ?? null]);
$app->renderJson(['error' => 'User not found'], 404);
$app->redirect('/utenti', 303);

Debug and native PHP errors

$app = new GonzoPHP(['debug' => true]);

Debug defaults to false. The constructor sets PHP display_errors to 1 only
when debug is exactly true, otherwise to 0. This setting applies from construction
onward for the current execution; it is not restored after run().
PHP error_reporting, log_errors and error_log remain configured by the host.
Debug does not enable reporting levels that PHP has disabled.

Gonzo does not catch exceptions centrally, format diagnostic pages, clean
response headers, or buffer partial pages for recovery. Exceptions propagate to
the caller; uncaught errors are handled natively by PHP. There is no custom 500
response or guarantee that previously emitted output can be replaced.
The existing HEAD-only buffer remains to suppress response bodies.

Configure display_errors=Off and log_errors=On in production PHP settings;
errors before the constructor and startup/parse errors cannot be controlled by
this runtime switch. Keep diagnostics enabled only in local development and
avoid including secrets in exception messages.

CONFIGURATION

The default setup needs no configuration arguments:

$app = new GonzoPHP();
$app->run();

The constructor accepts an optional array of overrides:

$app = new GonzoPHP([
    'root' => __DIR__,
    'handlers' => __DIR__ . '/custom-handlers',
    'views' => __DIR__ . '/custom-views',
]);

The root option defaults to the parent directory of the framework directory.
The handlers and views defaults are derived from the selected root, so passing
only 'root' relocates both. Explicit handlers or views paths take precedence.
Root is a filesystem path, not a URL or an Apache document-root setting.
Omitted options keep their defaults. Use absolute filesystem paths for custom
directories. The views setting selects the template directory for render().
If custom directories are inside the document root, update .htaccess to protect
them too: changing configuration does not update Apache access rules.

CONVENTIONS

Use lowercase filenames and directory names, except for uppercase __METHOD__ prefixes, special dynamic
__ITEM__ directories and the explicitly named AGENTS.md and README.txt files.
Use UpperCamelCase class names (GonzoPHP) and English code comments.
The existing local project folder keeps its name, GonzoPHP.

ACCESS PROTECTION

The root .htaccess centralizes access protection: it blocks direct requests
to gonzophp, handlers, views, tests, AGENTS.md, and README.txt. No internal .htaccess
files are required in these directories.
Directory listings are disabled. These protections do not prevent PHP from
including application files internally.

After deployment, verify:
- / displays Gonzo PHP.
- A path without a matching handler, such as /utenti/davide, returns HTTP 404.
- /handlers/index.php, /views/, and /gonzophp/gonzo.php return HTTP 403.
- /tests/run.php returns HTTP 403, if the tests directory was deployed.
- /AGENTS.md and /README.txt return HTTP 403.
- An existing directory without an index returns HTTP 403.

These files must be served through the intended Apache configuration for the
protections to apply. Serving the project with a different server requires
recreating and verifying the same protections.

ROUTER TESTS

Run the tests from the project directory after changing the router:

php tests/run.php

The script needs only the PHP command line. It starts PHP's built-in server on
a free local port, sends requests to the routes in tests/handlers, and prints
any failures. The exit code is 0 on success and 1 otherwise. Application
handlers are not used. Apache rules in .htaccess are not covered; verify them
separately as described above. The fixtures include symbolic links.

WORKING WITH AI

Ask your coding assistant to read AGENTS.md before making changes. Not all
assistants load that file automatically. Keep both documents updated as real
features are added; do not treat planned APIs as already available.

CSRF FORM EXAMPLE

csrfToken(): string starts or reuses a PHP session and returns a reusable token
from 32 secure random bytes. The reserved session key is gonzo_csrf_token.
Call it in the GET handler before output and pass the token to the view.
Render an escaped hidden input named _csrf; keep form markup in plain PHP/HTML.

requireCsrf(): void must be called explicitly at the start of each POST form
handler, before output or side effects. It starts or reuses the session, accepts
only POST, and compares the submitted _csrf string with the stored token using
hash_equals(). Missing, array-valued, or mismatched tokens return 403 Forbidden
and exit. Validation does not generate a token. Other request bodies, JSON,
headers, and HTTP methods are not supported by this helper.

Sessions are not started by the constructor or router. Session settings and
closing remain application-owned; configure cookies before starting a session.
These helpers do not close an existing session. Startup failures raise
RuntimeException. CSRF checks do not replace authorization or input validation.
Do not put CSRF tokens in URLs, logs, or shared caches. Pages containing tokens
must not be cached across visitors. Tokens are not one-time nonces and do not
rotate per submission; the application can unset the reserved key to invalidate
one. PHP session expiry also invalidates it.

The bundled /csrf example uses handlers/csrf.php, handlers/__POST__csrf.php,
and views/csrf.php. After CSRF validation, both valid and invalid name submissions
store temporary feedback in the session and redirect to /csrf with 303. The next
GET displays escaped feedback and restores invalid input, then consumes it.
Refreshing does not repeat the POST or show the feedback again. HEAD does not
consume feedback. No application data is persisted; invalid CSRF still returns 403.


FORM HANDLER RESPONSES

HTML form handlers follow Post/Redirect/Get: GET handlers prepare and render
views; handlers that process changes (POST, or PUT/PATCH/DELETE where applicable)
finish with redirect() using status 303 to an application-controlled GET route.
Do not render views from these mutation handlers. On ordinary input-validation
errors, store feedback and appropriate non-sensitive field values temporarily in
the session, then redirect too. The GET handler reads and removes this feedback;
HEAD must not consume it. Never retain passwords or other secrets as old input.
Security checks may terminate directly with 403, and unexpected failures may
propagate normally. API endpoints may return JSON or an appropriate empty
response instead of redirecting. This is an application convention, not a router
restriction; native HTML forms support GET/POST, and requireCsrf() currently
supports POST form fields only.

## Optional MySQL connection (PDO)

The framework can lazily create one PDO connection per GonzoPHP instance:

```php
$app = new GonzoPHP([
    'database' => [
        'host' => 'localhost',
        'dbname' => 'my_application',
        'port' => 3306,
        'charset' => 'utf8mb4',
        'username' => 'my_user',
        'password' => 'my_password',
    ],
]);

$query = $app->db()->prepare('SELECT * FROM companies WHERE id = :id');
$query->execute(['id' => 42]);
$company = $query->fetch();
```

Only dbname is required inside database. Defaults: host localhost, port 3306,
charset utf8mb4, username and password empty strings. Port must be an integer
between 1 and 65535. The DSN is assembled internally; no DSN input is needed.
Database configuration is optional: construction and routing never connect.
Calling db() without valid configuration raises InvalidArgumentException.
The pdo_mysql extension is required only when using db().

The returned object is native PDO, reused by subsequent db() calls on that
instance. PDO uses exception errors, associative fetches, and native prepared
statements. Queries and transactions belong to application code; there is no
query builder or ORM. Connection failures propagate as PDOException and can
be retried by calling db() again. Never display connection errors to visitors.
Keep real credentials out of version control and source them from private
application configuration or environment variables.

With host localhost, PDO MySQL may use the PHP-configured Unix socket and ignore
the port. Use 127.0.0.1 when a TCP connection on the specified port is required.
config('database') returns the supplied configuration, not merged DB defaults;
defaults and validation are applied when db() first connects.

## User credentials

The optional users configuration is a username => password hash map. By default
it contains the demo user "user" with password "password", stored as a hash.
Replace this account before deployment, or disable it with ['users' => []].
Supplying a users map replaces the entire default map; the demo account is not
retained unless explicitly included.

```php
$app = new GonzoPHP([
    'users' => [
        'mario' => '$2y$...', // Replace with a complete generated hash.
        'luigi' => '$2y$...',
    ],
]);

$valid = $app->authenticate($username, $password);
```

Generate each hash once when setting or changing a password:

```php
echo password_hash('your-password', PASSWORD_DEFAULT);
```

PHP automatically generates a random salt and includes the algorithm settings
in the hash. Use a strong, unique password; hashing does not make a weak password
strong. Copy the complete result into private application configuration, using
a single-quoted PHP string to preserve dollar signs. Do not generate
hashes on every request, store plaintext passwords, or commit real credentials.
authenticate(string $username, string $password): bool uses password_verify().
Unknown usernames and wrong passwords return false. Matching is case-sensitive;
usernames and passwords are not trimmed or normalized. Invalid users configuration
or a non-string hash for the selected user raises InvalidArgumentException.

Override only protected getPasswordHash(string $username): ?string in a GonzoPHP
subclass to retrieve hashes from a database or another source. Return null for
unknown users. For example, with an application-owned users table:

```php
class MyApp extends GonzoPHP
{
    protected function getPasswordHash(string $username): ?string
    {
        $query = $this->db()->prepare(
            'SELECT password_hash FROM users WHERE username = :username'
        );
        $query->execute(['username' => $username]);
        $hash = $query->fetchColumn();

        return $hash === false ? null : $hash;
    }
}
```

Credential verification does not start a session, set a logged-in user, redirect,
or authorize a route. Applications own login/logout handlers, CSRF validation,
login rate limiting, session regeneration after successful login, and session state.
Continue using requireAccess() for protected handlers. The default account is for local demos only; see the starter login page below.

## Starter login page

The default application includes GET /login (handlers/login.php), POST /login
(handlers/__POST__login.php), and views/login.php. The shared navbar links to /login.
The page uses the shared Pico CSS layout. Default demo credentials: user / password.

POST validates CSRF before verifying string credentials with authenticate().
Invalid input or credentials store one generic error and only the username as
old input, then redirect to /login with 303. GET consumes this feedback; HEAD
does not. Passwords are never stored in session feedback or rendered back.
On success the session ID is regenerated, $_SESSION['username'] records the
username, old feedback and the CSRF token are removed, and a 303 redirects to
/login. The page then displays the escaped authenticated username. Login
pages use the ordinary render() method. The shared navbar provides a CSRF-protected logout link.

Applications using this login can start or reuse their session before checking
$app->requireAccess(isset($_SESSION['username'])). The router does not start
sessions automatically. This starter does not implement login rate limiting.

## Starter navbar and logout

views/shared/header.php starts or reuses the session through csrfToken() before
output. All starter pages using this header
show a right-aligned login link for anonymous visitors, or an escaped
"hello, {username}" and logout control for authenticated visitors. The logout
link points to GET /logout?_csrf=TOKEN and uses onclick="return confirm('are you sure?')".
Cancel prevents ordinary click navigation. This dialog and rel="nofollow" do not
prevent prefetch or automatic requests; GET with a valid token performs logout.
The token appears in the URL and may be recorded in browser history or logs.
The framework constructor and router still do not start sessions automatically.

handlers/logout.php validates the query-string CSRF token against the session, removes username, login feedback,
and the CSRF token from the session, regenerates the session ID (invalidating
the old ID), and redirects to / with HTTP 303. Other session values are retained.
HEAD /logout returns without changing session state. POST /logout returns 405.
Missing, array-valued, or mismatched query tokens return 403. requireCsrf() remains
unchanged and supports POST form fields only.

## HTML rendering

Call render() once per handler to produce the complete HTML response, before any
output, and emit no output afterward. This is a convention, not a runtime counter.
Compose shared templates using ordinary PHP includes with fixed paths:

```php
<?php include __DIR__ . '/shared/header.php'; ?>
<!-- Page content -->
<?php include __DIR__ . '/shared/footer.php'; ?>
```

Includes inherit $app and $data. Never derive include paths from request input.
render() requires the main view directly, without an output buffer or automatic
ETag/conditional-response handling. Cache policy belongs to the application.
PHP session cache-limiter headers remain unchanged when a session starts.
The router's existing HEAD-only buffer still suppresses response bodies.
