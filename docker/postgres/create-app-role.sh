#!/bin/sh
set -eu

# O papel usado pelo Laravel é dono do banco e pode executar migrações.
psql --set=ON_ERROR_STOP=1 --username="$POSTGRES_USER" --dbname="$POSTGRES_DB" <<'SQL'
\getenv db_name POSTGRES_DB
\getenv app_user ODSIGN_DB_USER
\getenv app_password ODSIGN_DB_PASSWORD
CREATE ROLE :"app_user" LOGIN PASSWORD :'app_password';
ALTER DATABASE :"db_name" OWNER TO :"app_user";
SQL
