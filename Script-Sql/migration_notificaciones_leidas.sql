ALTER TABLE `notificaciones_usuarios`
  ADD COLUMN `leida` tinyint(1) NOT NULL DEFAULT 0 AFTER `fecha_recibido`;