BEGIN;

ALTER TABLE dt_purchase_order_lines
    ADD COLUMN IF NOT EXISTS quantity_received BIGINT NOT NULL DEFAULT 0;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint
        WHERE conname = 'dt_purchase_order_lines_quantity_received_check'
    ) THEN
        ALTER TABLE dt_purchase_order_lines
            ADD CONSTRAINT dt_purchase_order_lines_quantity_received_check
            CHECK (quantity_received >= 0);
    END IF;
END;
$$;

COMMENT ON COLUMN dt_purchase_order_lines.quantity_received IS
    'Cumulative quantity physically received. Positive deltas are also recorded as receipt movements in the stock ledger.';

COMMIT;
