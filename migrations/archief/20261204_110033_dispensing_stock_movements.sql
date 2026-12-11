BEGIN;

ALTER TABLE st_company_product_stock_movements
    ADD COLUMN IF NOT EXISTS dispensing_history_id BIGINT;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'st_company_product_stock_movements_dispensing_history_fk') THEN
        ALTER TABLE st_company_product_stock_movements
            ADD CONSTRAINT st_company_product_stock_movements_dispensing_history_fk
            FOREIGN KEY (company_id, dispensing_history_id)
            REFERENCES st_dispensing_history(company_id, id) ON DELETE RESTRICT;
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'st_company_product_stock_movements_dispensing_check') THEN
        ALTER TABLE st_company_product_stock_movements
            ADD CONSTRAINT st_company_product_stock_movements_dispensing_check
            CHECK (dispensing_history_id IS NULL OR movement_type IN ('dispense', 'correction'));
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'st_company_product_stock_movements_single_source_check') THEN
        ALTER TABLE st_company_product_stock_movements
            ADD CONSTRAINT st_company_product_stock_movements_single_source_check
            CHECK (purchase_order_line_id IS NULL OR dispensing_history_id IS NULL);
    END IF;
END;
$$;

CREATE INDEX IF NOT EXISTS st_company_product_stock_movements_dispensing_history_idx
    ON st_company_product_stock_movements (company_id, dispensing_history_id, company_product_id, created_at, id)
    WHERE dispensing_history_id IS NOT NULL;

COMMENT ON COLUMN st_company_product_stock_movements.dispensing_history_id IS
    'Completed dispensing history whose sale or correction caused this stock movement.';

COMMIT;
