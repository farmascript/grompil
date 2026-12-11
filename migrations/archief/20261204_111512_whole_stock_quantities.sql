BEGIN;

DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM st_company_product_stock_movements
        WHERE quantity_delta <> trunc(quantity_delta)
    ) OR EXISTS (
        SELECT 1 FROM dt_company_product_stock_settings
        WHERE minimum_stock <> trunc(minimum_stock)
           OR reorder_threshold <> trunc(reorder_threshold)
           OR order_quantity <> trunc(order_quantity)
    ) OR EXISTS (
        SELECT 1 FROM dt_purchase_order_lines
        WHERE quantity_ordered <> trunc(quantity_ordered)
    ) THEN
        RAISE EXCEPTION 'Fractional stock/order quantities exist; correct these rows before applying the whole-number quantity migration.';
    END IF;
END;
$$;

ALTER TABLE dt_company_product_stock_settings
    ALTER COLUMN minimum_stock TYPE BIGINT USING minimum_stock::BIGINT,
    ALTER COLUMN reorder_threshold TYPE BIGINT USING reorder_threshold::BIGINT,
    ALTER COLUMN order_quantity TYPE BIGINT USING order_quantity::BIGINT;

ALTER TABLE st_company_product_stock_movements
    ALTER COLUMN quantity_delta TYPE BIGINT USING quantity_delta::BIGINT;

ALTER TABLE dt_purchase_order_lines
    ALTER COLUMN quantity_ordered TYPE BIGINT USING quantity_ordered::BIGINT;

COMMENT ON COLUMN st_company_product_stock_movements.quantity_delta IS
    'Signed whole-unit stock change. Stock counts are integer units.';
COMMENT ON COLUMN dt_company_product_stock_settings.minimum_stock IS
    'Whole-unit minimum stock count.';
COMMENT ON COLUMN dt_company_product_stock_settings.reorder_threshold IS
    'Whole-unit reorder threshold.';
COMMENT ON COLUMN dt_company_product_stock_settings.order_quantity IS
    'Whole-unit default quantity to order.';
COMMENT ON COLUMN dt_purchase_order_lines.quantity_ordered IS
    'Whole-unit quantity ordered for this product line.';

COMMIT;
