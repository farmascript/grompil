CREATE INDEX IF NOT EXISTS dt_company_product_locations_active_code_idx
    ON dt_company_product_locations (company_id, lower(location_code), company_product_id, id)
    WHERE is_active;

CREATE INDEX IF NOT EXISTS st_company_product_stock_movements_location_balance_idx
    ON st_company_product_stock_movements (company_id, company_product_id, location_id)
    WHERE location_id IS NOT NULL;
