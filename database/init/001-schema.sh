#!/bin/bash
set -euo pipefail

mysql_cmd=(mysql --protocol=socket -uroot -p"${MYSQL_ROOT_PASSWORD}")

"${mysql_cmd[@]}" <<SQL
CREATE DATABASE IF NOT EXISTS \`cats_test\`
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON \`cats_test\`.* TO '${MYSQL_USER}'@'%';
FLUSH PRIVILEGES;
SQL

"${mysql_cmd[@]}" "${MYSQL_DATABASE}" < /opt/db/schema.sql
"${mysql_cmd[@]}" cats_test < /opt/db/schema.sql

echo "Meow data schema initialized for ${MYSQL_DATABASE} and cats_test."
