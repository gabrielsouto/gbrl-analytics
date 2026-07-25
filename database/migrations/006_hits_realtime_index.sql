-- 006 Realtime index
-- Composite index to make "visitors in the last N minutes" queries fast:
-- the live panel filters analytics_hits by site_id + occurred_at, and the
-- existing indexes cover only (site_id, date) or (occurred_at) separately.
ALTER TABLE analytics_hits
    ADD KEY idx_hits_site_occurred (site_id, occurred_at);
