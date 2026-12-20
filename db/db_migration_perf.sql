/* ==============================================================
   SlopeGuard — Performance Indexes Migration
   Run once in phpMyAdmin or MySQL CLI to speed up dashboard,
   serial monitor, and summary queries.
   ============================================================== */

ALTER TABLE `sensor_readings`
  ADD INDEX `idx_readings_node_created` (`node_id`, `created_at`),
  ADD INDEX `idx_readings_node_id`      (`node_id`, `id`);
