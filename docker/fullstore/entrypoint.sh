#!/usr/bin/env bash
#
# First-run provisioner for the full-store sandbox. On the very first boot it
# ingests the CS-Cart kit, links the repo addons, runs the console installer,
# enables development mode and clears the cache; a sentinel file in the docroot
# volume makes every later boot skip straight to Apache (only re-linking addons
# so a freshly added addon dir shows up).
set -euo pipefail

DOCROOT=/var/www/html
KIT=/kit
SENTINEL="$DOCROOT/.novoton-provisioned"

DB_HOST="${CSCART_DB_HOST:-db}"
DB_NAME="${CSCART_DB_NAME:-cscart}"
DB_USER="${CSCART_DB_USER:-cscart}"
DB_PASSWORD="${CSCART_DB_PASSWORD:-cscart}"
ADMIN_EMAIL="${CSCART_ADMIN_EMAIL:-admin@example.com}"
ADMIN_PASSWORD="${CSCART_ADMIN_PASSWORD:-admin}"
LICENSE="${CSCART_LICENSE_KEY:-}"
HTTP_HOST="${CSCART_HTTP_HOST:-localhost:8080}"
# Storefront theme. Empty = auto: prefer the modern nova_theme when the kit
# ships it (that's what production runs — its product templates fire the hook
# anchors the travel addons' PDP booking form + location line attach to),
# falling back to classic responsive. Set CSCART_THEME=responsive to force.
THEME="${CSCART_THEME:-}"

log() { echo "[entrypoint] $*"; }

# The working tree's link-addons.sh when the repo is mounted (a new addon in its
# map is linked by a plain restart), else the copy baked into the image.
LINK_ADDONS=/repo/docker/fullstore/link-addons.sh
[ -f "$LINK_ADDONS" ] || LINK_ADDONS=/usr/local/bin/link-addons.sh

wait_for_db() {
    # Probe with PHP's mysqli — the exact driver CS-Cart uses, and always
    # present in this image. (The old `mysqladmin ping` broke once the
    # php:*-apache base moved to Debian trixie, whose MariaDB client 11.x
    # dropped the mysql-named tools; the command was simply absent.)
    log "Waiting for the database at ${DB_HOST}..."
    for _ in $(seq 1 60); do
        if php -r 'mysqli_report(MYSQLI_REPORT_OFF); $c=@mysqli_connect(getenv("CSCART_DB_HOST")?:"db", getenv("CSCART_DB_USER")?:"cscart", getenv("CSCART_DB_PASSWORD")?:"cscart"); exit($c?0:1);' >/dev/null 2>&1; then
            log "Database is ready."
            return 0
        fi
        sleep 2
    done
    log "FATAL: database never became ready." >&2
    exit 1
}

ingest_kit() {
    # Accept either a .zip archive or an already-extracted directory in /kit
    # (same contract as docker/test-db/build.sh's CSCART_SRC).
    local zip src inner tmp pick='' candidate
    if [ -f "$KIT/install/index.php" ]; then
        # The kit extracted straight into ./kit.
        :
    else
        # Several kits (an old one left next to a new one, zipped or extracted,
        # e.g. cscart_v4.21.2.zip and cscart_v4.22.1/): the highest version in
        # the name that is a full kit (has install/index.php). An upgrade
        # package (upgrade_4.21.2-4.22.1…) is not a kit: it goes to the
        # admin's Upgrade center, and is skipped here though its name sorts last.
        while IFS= read -r candidate; do
            # No `| grep -q` here: it stops at the first match, the lister
            # still writing gets SIGPIPE, and pipefail reads that as "no
            # match", so every real kit (thousands of files) was skipped.
            if [ -d "$KIT/$candidate" ]; then
                [ -n "$(find "$KIT/$candidate" -maxdepth 3 -type f -path '*/install/index.php' -print -quit 2>/dev/null)" ] && pick=$candidate
            elif [ "$(unzip -Z1 "$KIT/$candidate" 2>/dev/null | grep -cE '(^|/)install/index\.php$' || true)" -gt 0 ]; then
                pick=$candidate
            fi
            [ -n "$pick" ] && break
            log "Skipping ${candidate}: not a full CS-Cart kit (an upgrade package goes to Admin -> Upgrade center)."
        done < <(find "$KIT" -mindepth 1 -maxdepth 1 \( -iname '*.zip' -o -type d \) ! -name '.*' -printf '%f\n' 2>/dev/null | sort -rV)
    fi
    case "$pick" in
        *.zip|*.ZIP)
            zip="$KIT/$pick"
            log "Unzipping kit: $zip"
            tmp="$(mktemp -d)"
            unzip -q "$zip" -d "$tmp"
            src="$tmp"
            ;;
        "")
            src="$KIT"
            ;;
        *)
            log "Using the extracted kit: $KIT/$pick"
            src="$KIT/$pick"
            ;;
    esac

    # Normalise: CS-Cart zips often nest under one top-level folder. Locate the
    # dir that actually contains install/index.php.
    if [ ! -f "$src/install/index.php" ]; then
        inner="$(find "$src" -maxdepth 3 -type f -path '*/install/index.php' 2>/dev/null | head -n1 || true)"
        if [ -n "$inner" ]; then
            src="$(dirname "$(dirname "$inner")")"
        fi
    fi

    if [ ! -f "$src/install/index.php" ]; then
        log "FATAL: no CS-Cart kit found in ./kit (need a cscart_*.zip or an extracted dir with install/index.php)." >&2
        exit 1
    fi

    log "Copying CS-Cart into the docroot..."
    cp -a "$src/." "$DOCROOT/"
}

resolve_theme() {
    if [ -n "$THEME" ]; then
        log "Storefront theme (from CSCART_THEME): $THEME"
        return 0
    fi
    if [ -d "$DOCROOT/var/themes_repository/nova_theme" ]; then
        THEME=nova_theme
        log "Storefront theme: nova_theme (kit ships it — matches production)."
    else
        THEME=responsive
        log "Storefront theme: responsive (kit has no nova_theme)."
    fi
}

write_install_config() {
    log "Writing install/config.php..."
    cat > "$DOCROOT/install/config.php" <<PHP
<?php
return array(
    // fgo_invoicing is intentionally NOT installed by the console installer:
    // its install fatals (exit 255) here (Romanian e-invoicing addon, needs
    // api.fgo.ro credentials), which would abort the whole provision. The
    // three travel addons install cleanly. install-addons.php still ATTEMPTS
    // fgo afterward (tolerated), so it activates if its install ever succeeds.
    'addons' => array('travel_core', 'novoton_holidays', 'sphinx_holidays'),
    'cart_settings' => array(
        'email' => '${ADMIN_EMAIL}',
        'password' => '${ADMIN_PASSWORD}',
        'secret_key' => 'novotonbun-fullstore-secret',
        'languages' => array('en', 'ro'),
        'main_language' => 'en',
        'demo_catalog' => false,
        'theme_name' => '${THEME}',
        'license_number' => '${LICENSE}',
    ),
    'database_settings' => array(
        'host' => '${DB_HOST}',
        'name' => '${DB_NAME}',
        'user' => '${DB_USER}',
        'password' => '${DB_PASSWORD}',
        'table_prefix' => 'cscart_',
        'database_backend' => 'mysqli',
        'notify' => false,
        'allow_override' => 'Y',
    ),
    'server_settings' => array(
        'http_host' => '${HTTP_HOST}',
        'http_path' => '',
        'https_host' => '${HTTP_HOST}',
        'https_path' => '',
        // false: the addons are symlinked to the read-only /repo mount, so
        // CS-Cart's chmod-everything pass would fail on them and abort the
        // install. This entrypoint runs the installer as root and
        // chown -R www-data's the docroot afterward, so the installer's own
        // permission pass is unnecessary.
        'correct_permissions' => false,
    ),
);
PHP
}

enable_dev_mode() {
    # DEVELOPMENT turns on template recompilation (compile_check) + error
    # display, so storefront/admin .tpl edits show up without a manual cache
    # clear. config.local.php is included before init, so appending is fine.
    local cfg="$DOCROOT/config.local.php"
    if [ -f "$cfg" ] && ! grep -q "define('DEVELOPMENT'" "$cfg"; then
        printf "\n// Local sandbox: recompile templates on change, show errors.\nif (!defined('DEVELOPMENT')) { define('DEVELOPMENT', true); }\n" >> "$cfg"
        log "Enabled DEVELOPMENT mode in config.local.php."
    fi
}

serve_own_url() {
    # CS-Cart's SEO add-on checks URL rewriting by fetching its own URL
    # (http://${HTTP_HOST}/check_url_rewrite.html) from INSIDE this container
    # and expects HTTP 200. The store URL carries the HOST's published port
    # (localhost:8080) while Apache listens on 80 in here, so that request hit
    # a closed port and the admin said "SEO-friendly URLs are disabled", though
    # mod_rewrite and .htaccess work. Apache also listens on the store URL's
    # port, and a store host name other than localhost resolves to this
    # container. Written at every start: /etc lives in the image, not a volume.
    local host="${HTTP_HOST%%/*}" name port=80 conf=/etc/apache2/conf-enabled/zz-cscart-own-url.conf
    name="${host%%:*}"
    case "$host" in *:*) port="${host##*:}" ;; esac

    if [[ "$port" =~ ^[0-9]+$ ]] && [ "$port" != "80" ]; then
        cat > "$conf" <<CONF
# Written by entrypoint.sh: the store URL (${HTTP_HOST}) answers inside the
# container too, for CS-Cart's SEO-friendly URL check.
Listen ${port}
<VirtualHost *:${port}>
    DocumentRoot /var/www/html
</VirtualHost>
CONF
        log "Apache also listens on ${port}, the store URL's port (CS-Cart's SEO check calls the store from in here)."
    else
        rm -f "$conf"
    fi

    if [ -n "$name" ] && [ "$name" != "localhost" ] && ! [[ "$name" =~ ^[0-9.]+$ ]] \
        && ! getent hosts "$name" >/dev/null 2>&1; then
        echo "127.0.0.1 ${name}" >> /etc/hosts
        log "Mapped ${name} to this container in /etc/hosts (same check)."
    fi
}

provision() {
    log "=== First-run provisioning ==="
    ingest_kit
    resolve_theme

    log "Linking repo addons into the docroot..."
    DOCROOT="$DOCROOT" REPO=/repo bash "$LINK_ADDONS"

    write_install_config

    log "Running the CS-Cart console installer (this can take a few minutes)..."
    # Judged by its result, not its exit status: the installer writes the real
    # database settings into config.local.php only once everything, the add-ons
    # in install/config.php included, is installed. A PHP fatal in an add-on's
    # install (the installer itself prints nothing about it) left the kit's
    # %DB_HOST% placeholders there, a store saying "CS-Cart is not installed",
    # and this script reporting "store is live". Now it stops with the PHP
    # error; the restart policy retries, so a fixed add-on (read live from
    # /repo) installs on the next start.
    local install_errors=/tmp/cscart-install-errors.log
    rm -f "$install_errors"
    ( cd "$DOCROOT/install" && php -d log_errors=1 -d error_log="$install_errors" index.php ) \
        || log "console installer exited with status $?."
    if grep -q '%DB_HOST%' "$DOCROOT/config.local.php" 2>/dev/null; then
        log "FATAL: the CS-Cart console installer did not finish: the store is NOT installed." >&2
        if [ -s "$install_errors" ]; then
            log "PHP errors during the install (last 30 lines):" >&2
            tail -n 30 "$install_errors" | sed 's/^/    /' >&2
        else
            log "No PHP error was logged: read the installer's own output above." >&2
        fi
        exit 1
    fi

    log "Verifying addon install order (reconciling any the installer missed)..."
    php /usr/local/bin/install-addons.php || log "install-addons.php reported an issue (non-fatal); check the admin Add-ons page."

    # Second link pass: the installer only NOW copied the chosen theme into
    # design/themes/<theme>, so the first pass (which guards on that dir
    # existing) skipped the theme-level overlays. Re-running is idempotent
    # and picks them up — without this, the storefront booking form /
    # location line templates would be missing until the next restart.
    log "Re-linking addon design files for the installed theme..."
    DOCROOT="$DOCROOT" REPO=/repo bash "$LINK_ADDONS"

    enable_dev_mode

    log "Clearing the template/cache dir..."
    rm -rf "${DOCROOT:?}/var/cache/"* 2>/dev/null || true

    log "Fixing docroot ownership for Apache..."
    chown -R www-data:www-data "$DOCROOT" 2>/dev/null || true

    touch "$SENTINEL"
    log "=== Provisioning complete — store is live ==="
}

wait_for_db
serve_own_url

if [ ! -f "$SENTINEL" ]; then
    provision
else
    log "Already provisioned; re-linking addons for freshness."
    DOCROOT="$DOCROOT" REPO=/repo bash "$LINK_ADDONS" || true
fi

exec "$@"
