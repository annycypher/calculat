#!/bin/sh
# Non-production test: fetch WordPress 7.1.4 into /tmp and inspect filename fidelity.
set -u
D=/tmp/calc-wp-core-7.1.4
rm -rf "$D"
mkdir -p "$D"
/usr/bin/php8.2 /home/n/novidesiru/wp-cli.phar --path="$D" core download --version=7.1.4 --skip-content --force
rc=$?
echo "DOWNLOAD_EXIT=$rc"
echo "PHP_AI_CLIENT_FILES=$(find "$D/wp-includes/php-ai-client" -type f 2>/dev/null | wc -l)"
echo "API_BASED_FILES"
find "$D/wp-includes/php-ai-client/src/Providers/ApiBasedImplementation" -maxdepth 1 -type f -printf '%f\n' 2>/dev/null | sort
echo "EXPECTED_NAME_PRESENT"
test -f "$D/wp-includes/php-ai-client/src/Providers/ApiBasedImplementation/AbstractApiBasedModelMetadataDirectory.php" && echo YES || echo NO
rm -rf "$D"
