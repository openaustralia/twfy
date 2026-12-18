#!/usr/bin/env bash
# Installs the Xapian PHP extension for the PHP that setup-php put on the PATH, so the search specs run in CI.
# Builds the bindings into the folder given, unless a cached build is already there. Ubuntu's libxapian-dev is the
# same 1.4.22 as the bindings, which are the version production builds (xapian_version in infrastructure).
set -euo pipefail

build_dir="$1"
version="${XAPIAN_VERSION:?}"
sha256="${XAPIAN_BINDINGS_SHA256:?}"

sudo apt-get update
sudo apt-get install -y libxapian-dev

if [[ ! -f "$build_dir/xapian.so" ]]; then
    work="$(mktemp -d)"
    curl -fsSL -o "$work/bindings.tar.xz" "https://oligarchy.co.uk/xapian/$version/xapian-bindings-$version.tar.xz"
    echo "$sha256  $work/bindings.tar.xz" | sha256sum -c -
    tar -xf "$work/bindings.tar.xz" -C "$work"
    (cd "$work/xapian-bindings-$version" && ./configure --with-php PHP_CONFIG="$(command -v php-config)" && make -j"$(nproc)")
    mkdir -p "$build_dir"
    cp "$work/xapian-bindings-$version/php/.libs/xapian.so" "$build_dir/"
fi

sudo cp "$build_dir/xapian.so" "$(php-config --extension-dir)/"
echo "extension=xapian.so" | sudo tee "$(php -r 'echo PHP_CONFIG_FILE_SCAN_DIR;')/20-xapian.ini" > /dev/null
php -r 'class_exists("XapianWritableDatabase") || exit(1); echo "Xapian ", Xapian::version_string(), "\n";'
