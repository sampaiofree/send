#!/bin/bash
# Sourced by the MySQL entrypoint during first initialization.
# Restrict the generated password to hex before interpolating it in SQL.
if [[ ! "${MYSQL_TEST_PASSWORD}" =~ ^[a-f0-9]{48}$ ]]; then
    echo "MYSQL_TEST_PASSWORD must be a 48-character lowercase hex value." >&2
    exit 1
fi

docker_process_sql <<SQL
CREATE DATABASE IF NOT EXISTS send_test CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE USER IF NOT EXISTS 'send_test'@'%' IDENTIFIED BY '${MYSQL_TEST_PASSWORD}';
GRANT ALL PRIVILEGES ON send_test.* TO 'send_test'@'%';
SQL
