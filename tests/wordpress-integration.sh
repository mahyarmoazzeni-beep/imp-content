#!/usr/bin/env bash
set -euo pipefail
# ONLY disposable CI containers. Never run this script against a shared database.
network="imp-ci-${GITHUB_RUN_ID:-local}-$$"
db="${network}-db"; wp="${network}-wp"
cleanup() { docker rm -f -v "$wp" "$db" >/dev/null 2>&1 || true; docker network rm "$network" >/dev/null 2>&1 || true; }
trap cleanup EXIT
docker network create "$network" >/dev/null
docker run -d --name "$db" --network "$network" -e MARIADB_DATABASE=imp_ci -e MARIADB_USER=imp_ci -e MARIADB_PASSWORD=imp-fixture-only -e MARIADB_ROOT_PASSWORD=imp-root-fixture mariadb:10.11 >/dev/null
docker run -d --name "$wp" --network "$network" -e WORDPRESS_DB_HOST="$db:3306" -e WORDPRESS_DB_NAME=imp_ci -e WORDPRESS_DB_USER=imp_ci -e WORDPRESS_DB_PASSWORD=imp-fixture-only -v "$PWD/iMP:/var/www/html/wp-content/plugins/iMP:ro" -v "$PWD/tests:/imp-tests:ro" wordpress:6.8-php8.3-apache >/dev/null
for i in $(seq 1 60); do if docker exec "$db" mariadb-admin ping -h localhost --silent >/dev/null 2>&1 && docker exec "$wp" test -f /var/www/html/wp-config.php; then break; fi; sleep 2; done
cli() { docker run --rm --network "$network" --volumes-from "$wp" --user 33:33 -e WORDPRESS_DB_HOST="$db:3306" -e WORDPRESS_DB_NAME=imp_ci -e WORDPRESS_DB_USER=imp_ci -e WORDPRESS_DB_PASSWORD=imp-fixture-only --workdir /var/www/html --entrypoint wp wordpress:cli-php8.3 "$@"; }
cli core install --url="http://$wp" --title='iMP isolated CI' --admin_user=imp-test-admin --admin_password='imp-test-fixture-only' --admin_email=fixture@example.invalid --skip-email
cli plugin activate iMP
cli eval-file /imp-tests/wp-database-check.php --user=imp-test-admin
# Simulate pre-archive schema only in this CI-only installation; check startup migration and preservation.
cli eval 'global $wpdb; $wpdb->insert(JMPAI_DB::table("history"), array("title"=>"migration sentinel","created_at"=>current_time("mysql"))); $wpdb->query("DROP TABLE " . JMPAI_DB::table("gsc_reports")); update_option("jmpai_db_version","22.7.0");' --user=imp-test-admin
cli eval-file /imp-tests/wp-database-check.php --user=imp-test-admin
cli eval 'global $wpdb; if (1 !== (int)$wpdb->get_var("SELECT COUNT(*) FROM " . JMPAI_DB::table("history") . " WHERE title = \"migration sentinel\"")) { throw new RuntimeException("Migration lost existing data"); } echo "PASS: migration preserved existing history\n";' --user=imp-test-admin
