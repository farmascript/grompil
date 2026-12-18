-- Shared, company-independent product master, keyed by CNK and source sequence.
-- Company-specific prices, stock, locations and assortment belong in separate
-- company-scoped tables and must not be added here.

BEGIN;

CREATE TABLE IF NOT EXISTS public.xt_prod (
    cnk             VARCHAR(7) NOT NULL,
    volgcode        INTEGER NOT NULL DEFAULT 0,
    description_nl  TEXT NOT NULL DEFAULT '',
    description_fr  TEXT NOT NULL DEFAULT '',
    source_code     VARCHAR(100) NOT NULL,
    created_at      TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at      TIMESTAMPTZ NOT NULL DEFAULT now(),
    CONSTRAINT xt_prod_pkey PRIMARY KEY (cnk, volgcode),
    CONSTRAINT xt_prod_cnk_nonempty_ck CHECK (btrim(cnk) <> ''),
    CONSTRAINT xt_prod_volgcode_nonnegative_ck CHECK (volgcode >= 0),
    CONSTRAINT xt_prod_source_code_nonempty_ck CHECK (btrim(source_code) <> '')
);

CREATE INDEX IF NOT EXISTS xt_prod_description_nl_prefix_idx
    ON public.xt_prod (lower(description_nl) text_pattern_ops);

CREATE INDEX IF NOT EXISTS xt_prod_description_fr_prefix_idx
    ON public.xt_prod (lower(description_fr) text_pattern_ops);

COMMENT ON TABLE public.xt_prod IS
    'Shared product master keyed by CNK and source sequence; descriptions and source are global, company data is stored separately.';
COMMENT ON COLUMN public.xt_prod.cnk IS
    'CNK stored as text so leading zeroes are preserved.';
COMMENT ON COLUMN public.xt_prod.volgcode IS
    'Source sequence within a CNK; sequence 0 is the main name and other values can retain synonyms.';
COMMENT ON COLUMN public.xt_prod.source_code IS
    'Identifier of the source used for the current canonical product record, e.g. SAM or a supplier code.';
COMMENT ON COLUMN public.xt_prod.created_at IS
    'Timestamp when this canonical product row was first created.';
COMMENT ON COLUMN public.xt_prod.updated_at IS
    'Timestamp of the latest change; writers should set this to now() when updating the row.';

COMMIT;
