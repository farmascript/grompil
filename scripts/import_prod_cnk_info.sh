#!/usr/bin/env bash
set -euo pipefail

if [[ $# -lt 1 ]]; then
    echo "Usage: $0 path/to/prod_cnk_info.csv [psql connection options...]" >&2
    exit 2
fi

csv_file=$1
shift

if [[ ! -f "$csv_file" ]]; then
    echo "CSV file not found: $csv_file" >&2
    exit 2
fi

if [[ "$csv_file" == *"'"* || "$csv_file" == *$'\n'* || ! "$csv_file" =~ ^[A-Za-z0-9_./-]+$ ]]; then
    echo "Use a CSV path containing only letters, digits, dot, underscore, slash or hyphen." >&2
    exit 2
fi

script_dir=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
project_root=$(dirname "$script_dir")
pgpass_file=$(mktemp)
chmod 600 "$pgpass_file"
trap 'rm -f -- "$pgpass_file"' EXIT

if ! connection_info=$(
    GROMPIL_IMPORT_ROOT="$project_root" \
    GROMPIL_IMPORT_PGPASS="$pgpass_file" \
    php -r '
        require rtrim(getenv("GROMPIL_IMPORT_ROOT"), "/") . "/includes/database_config.php";
        $config = grompil_database_config();
        $host = $config["host"];
        $port = $config["port"];
        $database = $config["name"];
        $user = $config["user"];
        $escape = static fn($value) => str_replace([chr(92), ":"], [chr(92) . chr(92), chr(92) . ":"], (string) $value);
        $passHost = str_starts_with($host, "/") ? "localhost" : $host;
        $passLine = implode(":", array_map($escape, [$passHost, $port, $database, $user, $config["password"]]));
        if (file_put_contents(getenv("GROMPIL_IMPORT_PGPASS"), $passLine . PHP_EOL, LOCK_EX) === false) {
            fwrite(STDERR, "Could not prepare the temporary PostgreSQL password file.\n");
            exit(1);
        }
        chmod(getenv("GROMPIL_IMPORT_PGPASS"), 0600);
        echo implode(PHP_EOL, [$host, $port, $database, $user]);
    '
); then
    echo "Could not read the application's private PostgreSQL configuration." >&2
    exit 1
fi

if [[ -z "$connection_info" ]]; then
    echo "The application's PostgreSQL configuration returned no connection details." >&2
    exit 1
fi

mapfile -t db_connection_parts <<< "$connection_info"
if [[ ${#db_connection_parts[@]} -ne 4 ]]; then
    echo "The application's PostgreSQL configuration returned incomplete connection details." >&2
    exit 1
fi
db_host=${db_connection_parts[0]}
db_port=${db_connection_parts[1]}
db_name=${db_connection_parts[2]}
db_user=${db_connection_parts[3]}

printf 'PostgreSQL: host=%s port=%s database=%s user=%s\n' "$db_host" "$db_port" "$db_name" "$db_user"

env -u PGHOST -u PGPORT -u PGUSER -u PGDATABASE -u PGPASSWORD -u PGPASSFILE \
    PGPASSFILE="$pgpass_file" \
    psql -X -h "$db_host" -p "$db_port" -U "$db_user" -d "$db_name" -v ON_ERROR_STOP=1 "$@" <<SQL
BEGIN;
SET LOCAL grompil.platform_operator = 'true';

CREATE TEMP TABLE prod_cnk_info_stage (
    cnk TEXT,
    pp TEXT,
    btw TEXT,
    codevvd TEXT,
    codetype TEXT,
    codewett TEXT,
    pptype TEXT,
    verkoopsvorm TEXT,
    bewaarcode TEXT,
    receptnodig TEXT,
    stupnr TEXT,
    ap TEXT
) ON COMMIT DROP;

\copy prod_cnk_info_stage FROM '$csv_file' WITH (FORMAT csv, HEADER true, ENCODING 'UTF8')

DO \$\$
BEGIN
    IF EXISTS (
        SELECT 1 FROM prod_cnk_info_stage
        WHERE cnk IS NULL OR cnk !~ '^[0-9]{7}\$'
           OR (NULLIF(btrim(pp), '') IS NOT NULL AND btrim(pp) !~ '^[0-9]+([.][0-9]{1,4})?\$')
           OR (NULLIF(btrim(ap), '') IS NOT NULL AND btrim(ap) !~ '^[0-9]+([.][0-9]{1,4})?\$')
    ) THEN
        RAISE EXCEPTION 'Invalid CNK or price format in prod_cnk_info.csv';
    END IF;

    IF EXISTS (
        SELECT cnk FROM prod_cnk_info_stage
        WHERE cnk NOT LIKE '09%'
        GROUP BY cnk HAVING count(*) > 1
    ) THEN
        RAISE EXCEPTION 'Duplicate CNK found in prod_cnk_info.csv after excluding 09-series';
    END IF;
END;
\$\$;

INSERT INTO public.dt_company_product_prices (
    company_id, company_product_id, cnk, price_type, amount,
    pp, ap, btw_code, code_vvd, code_type, code_wett, pp_type,
    verkoops_vorm, bewaarcode, recept_nodig, stup_nr, catalogue_source,
    vat_category, price_origin, created_by_user_code
)
SELECT
    NULL, NULL, cnk, 'catalog_info', NULL,
    NULLIF(btrim(pp), '')::NUMERIC(12,4), NULLIF(btrim(ap), '')::NUMERIC(12,4),
    btw, codevvd, codetype, codewett, pptype,
    verkoopsvorm, bewaarcode, receptnodig, stupnr, 'prod_cnk_info.csv',
    COALESCE(btw, ''), 'catalogue', NULL
FROM prod_cnk_info_stage
WHERE cnk NOT LIKE '09%'
ON CONFLICT (cnk)
    WHERE price_type = 'catalog_info' AND company_id IS NULL AND is_active
DO UPDATE SET
    pp = EXCLUDED.pp,
    ap = EXCLUDED.ap,
    btw_code = EXCLUDED.btw_code,
    code_vvd = EXCLUDED.code_vvd,
    code_type = EXCLUDED.code_type,
    code_wett = EXCLUDED.code_wett,
    pp_type = EXCLUDED.pp_type,
    verkoops_vorm = EXCLUDED.verkoops_vorm,
    bewaarcode = EXCLUDED.bewaarcode,
    recept_nodig = EXCLUDED.recept_nodig,
    stup_nr = EXCLUDED.stup_nr,
    catalogue_source = EXCLUDED.catalogue_source,
    vat_category = EXCLUDED.vat_category,
    price_origin = EXCLUDED.price_origin,
    valid_from = CURRENT_DATE,
    valid_until = NULL,
    created_at = now();

SELECT
    count(*) FILTER (WHERE cnk NOT LIKE '09%') AS imported_source_rows,
    count(*) FILTER (WHERE cnk LIKE '09%') AS skipped_09_rows
FROM prod_cnk_info_stage;

COMMIT;
SQL
