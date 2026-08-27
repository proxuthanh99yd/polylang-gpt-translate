#!/usr/bin/env bash

set -euo pipefail

DB_NAME=${1:?Usage: $0 <db-name> <db-user> <db-auth> <db-host> [wp-version] [skip-db-create]}
DB_USER=${2:?Usage: $0 <db-name> <db-user> <db-auth> <db-host> [wp-version] [skip-db-create]}
DB_AUTH=${3-}
DB_HOST=${4:?Usage: $0 <db-name> <db-user> <db-auth> <db-host> [wp-version] [skip-db-create]}
WP_VERSION=${5-latest}
SKIP_DB_CREATE=${6-false}

WP_TESTS_DIR=${WP_TESTS_DIR-/tmp/wordpress-tests-lib}
WP_CORE_DIR=${WP_CORE_DIR-/tmp/wordpress}
TMPDIR=${TMPDIR-/tmp}

download() {
    if command -v curl >/dev/null 2>&1; then
        curl -s "$1" > "$2"
    elif command -v wget >/dev/null 2>&1; then
        wget -nv -O "$2" "$1"
    else
        echo "curl or wget required" >&2
        exit 1
    fi
}

install_wp() {
    if [ -d "$WP_CORE_DIR" ]; then
        return
    fi

    mkdir -p "$WP_CORE_DIR"

    local archive_url
    if [ "$WP_VERSION" = "latest" ]; then
        archive_url="https://wordpress.org/latest.tar.gz"
    else
        archive_url="https://wordpress.org/wordpress-${WP_VERSION}.tar.gz"
    fi

    download "$archive_url" "$TMPDIR/wordpress.tar.gz"
    tar --strip-components=1 -zxmf "$TMPDIR/wordpress.tar.gz" -C "$WP_CORE_DIR"
}

install_test_suite() {
    if [ -d "$WP_TESTS_DIR/includes" ] && [ -d "$WP_TESTS_DIR/data" ]; then
        return
    fi

    mkdir -p "$WP_TESTS_DIR"
    svn co --quiet https://develop.svn.wordpress.org/trunk/tests/phpunit/includes/ "$WP_TESTS_DIR/includes"
    svn co --quiet https://develop.svn.wordpress.org/trunk/tests/phpunit/data/ "$WP_TESTS_DIR/data"
}

install_config() {
    local config_file="$WP_TESTS_DIR/wp-tests-config.php"

    download https://develop.svn.wordpress.org/trunk/wp-tests-config-sample.php "$config_file"
    sed -i.bak "s:dirname( __FILE__ ) . '/src/':'$WP_CORE_DIR/':" "$config_file"
    sed -i.bak "s/youremptytestdbnamehere/$DB_NAME/" "$config_file"
    sed -i.bak "s/yourusernamehere/$DB_USER/" "$config_file"
    sed -i.bak "s/yourpasswordhere/$DB_AUTH/" "$config_file"
    sed -i.bak "s|localhost|$DB_HOST|" "$config_file"
    rm -f "$config_file.bak"
}

create_db() {
    if [ "$SKIP_DB_CREATE" = "true" ]; then
        return
    fi

    mysqladmin create "$DB_NAME" --user="$DB_USER" -p"$DB_AUTH" --host="$DB_HOST" >/dev/null 2>&1 || true
}

install_wp
install_test_suite
install_config
create_db

echo "WordPress tests installed. Run: WP_TESTS_DIR=$WP_TESTS_DIR phpunit -c phpunit-wp.xml.dist"
