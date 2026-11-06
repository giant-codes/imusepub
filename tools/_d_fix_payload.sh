#!/usr/bin/env bash
set -uo pipefail
LIVE="$HOME/domains/darkquora.com/public_html"
cp -a "$LIVE/.htaccess" "$LIVE/.htaccess.bak-broken-apitbase" || exit 1
echo "backed up broken -> .htaccess.bak-broken-apitbase"
cat > "$LIVE/.htaccess" || exit 1
echo "written $(wc -l < "$LIVE/.htaccess") lines"
echo "===== sanity greps ====="
grep -n 'RewriteBase' "$LIVE/.htaccess" || echo "no RewriteBase (good)"
grep -c 'darkquora/public' "$LIVE/.htaccess"
echo "===== origin smoke (Host header, https proto) ====="
for p in / /about /sitemap.xml /what-is-carding /assets/js/feed-infinite.js /robots.txt; do
  code=$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 20 "http://127.0.0.1$p")
  echo "$code $p"
done
echo "===== legacy redirect check ====="
curl -s -o /dev/null -w 'index.php -> %{http_code} %{redirect_url}\n' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 20 http://127.0.0.1/index.php

__HTACCESS_MARKER__
Options -Indexes -MultiViews
DirectoryIndex index.php

<IfModule mod_mime.c>
    AddType application/manifest+json .webmanifest
    AddType application/javascript .js
</IfModule>

<IfModule php_module>
    php_value upload_max_filesize 50M
    php_value post_max_size 410M
    php_value max_file_uploads 8
</IfModule>

<FilesMatch "(?i)\.(sql|log|ini|env|bak|md|ps1|zip)$">
    Require all denied
</FilesMatch>

<IfModule mod_headers.c>
    # Six-month HSTS, no preload yet. Only Apache-served responses carry it: the
    # http->https 301 is emitted by Hostinger's edge, so it stays header-free.
    Header always set Strict-Transport-Security "max-age=15552000; includeSubDomains"

    # The worker script must never sit in the HTTP cache, or a deploy is not picked up.
    <FilesMatch "(?i)^sw\.js$">
        Header set Cache-Control "no-cache, must-revalidate"
        Header set Service-Worker-Allowed "/"
    </FilesMatch>
</IfModule>

<IfModule mod_rewrite.c>
    RewriteEngine On
    # Deliberately NO RewriteBase: every substitution below is relative, so the
    # same file is correct both under XAMPP (http://localhost/darkquora) and at
    # the domain apex on production. Absolute /darkquora/ paths here were what
    # 404'd the whole site after deploy.

    # Canonical host: www -> apex, single hop, path and query preserved.
    RewriteCond %{HTTP_HOST} ^www\.(.+)$ [NC]
    RewriteRule ^ https://%1%{REQUEST_URI} [R=301,L,NE]

    # Keep Laravel application code, exports and private storage off the web.
    RewriteRule ^(?:app|bootstrap|config|database|includes|resources|routes|storage|tests|tools|vendor|node_modules)(?:/|$) - [R=404,L]
    RewriteRule ^(?:artisan|composer\.(?:json|lock)|package(?:-lock)?\.json|phpunit\.xml|vite\.config\.js)$ - [R=404,L]
    RewriteRule (^|/)\. - [R=404,L]
    RewriteRule ^dashboard/logs(?:/|$) - [R=404,L]
    RewriteRule ^(?:assets|images)/.*\.(?:php[0-9]?|phtml|phar)(?:/|$) - [R=404,L,NC]

    # Preserve legacy bookmarks and query strings using clean public URLs.
    # `%1` captures the install prefix ('' at the apex, 'darkquora/' under
    # XAMPP) so the redirect target is right in both layouts.
    RewriteCond %{THE_REQUEST} \s/([^\s?]*?)(?:dashboard/)?communities/index\.php(?:[?\s]) [NC]
    RewriteRule ^(?:dashboard/)?communities/index\.php$ /%1communities [R=308,L,NE]
    RewriteCond %{THE_REQUEST} \s/([^\s?]*?)(?:dashboard/|public/)?index\.php(?:[?\s]) [NC]
    RewriteRule ^(?:dashboard/|public/)?index\.php$ /%1 [R=308,L,NE]
    RewriteCond %{THE_REQUEST} \s/([^\s?]*?)dashboard/ [NC]
    RewriteRule ^dashboard/(.+)\.php$ /%1$1 [R=308,L,NE]
    RewriteCond %{THE_REQUEST} \s/([^\s?]*?)dashboard/ [NC]
    RewriteRule ^dashboard/(.+?)/?$ /%1$1 [R=308,L,NE]
    RewriteCond %{THE_REQUEST} \s/([^\s?]*?)[^/\s?]*\.php(?:[?\s]) [NC]
    RewriteRule ^(.+?)\.php$ /%1$1 [R=308,L,NE]
    RewriteCond %{THE_REQUEST} \s/([^\s?]*?)public/ [NC]
    RewriteRule ^public/(.+)$ /%1$1 [R=308,L,NE]

    # Serve only public assets. DOCUMENT_ROOT is the install root under XAMPP but
    # the app root on production, so both candidate paths are tested.
    RewriteCond %{DOCUMENT_ROOT}/public/$1 -f [OR]
    RewriteCond %{DOCUMENT_ROOT}/darkquora/public/$1 -f
    RewriteRule ^(assets/.*|images/.*|sitemap(?:-main|-replies-[0-9]+)?\.xml|dashboard\.css|media\.js|telegram-posts\.js|favicon\.ico|robots\.txt|sw\.js)$ public/$1 [END]

    # Real files/dirs at the install root (verification html, index.php, ...).
    RewriteCond %{REQUEST_FILENAME} -f [OR]
    RewriteCond %{REQUEST_FILENAME} -d
    RewriteRule ^ - [END]

    # Forward dynamic requests to Laravel, including existing clean routes.
    RewriteRule ^ index.php [END]
</IfModule>
__EOF__
