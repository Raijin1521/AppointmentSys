USE barber_shop;

CREATE TABLE barbers (
	id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
	name VARCHAR(120) NOT NULL,
	is_active TINYINT(1) NOT NULL DEFAULT 1,
	created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
	PRIMARY KEY (id),
	KEY idx_barbers_active_name (is_active, name)
) ENGINE=InnoDB;

INSERT INTO barbers (id, name, is_active, created_at)
SELECT id, name, is_active, created_at
FROM users
WHERE role = 'barber';

ALTER TABLE barber_schedules DROP FOREIGN KEY fk_schedule_barber;
ALTER TABLE barber_schedules
	ADD CONSTRAINT fk_schedule_barber_staff FOREIGN KEY (barber_id) REFERENCES barbers (id)
		ON UPDATE CASCADE ON DELETE CASCADE;

ALTER TABLE appointments DROP FOREIGN KEY fk_appointment_barber;
ALTER TABLE appointments
	ADD CONSTRAINT fk_appointment_barber_staff FOREIGN KEY (barber_id) REFERENCES barbers (id)
		ON UPDATE CASCADE ON DELETE RESTRICT;

ALTER TABLE users
	MODIFY role ENUM('customer', 'barber', 'admin', 'user', 'owner') NOT NULL DEFAULT 'customer';

UPDATE users SET role = 'user' WHERE role = 'customer';
DELETE FROM users WHERE role = 'barber';

ALTER TABLE users
	MODIFY role ENUM('user', 'admin', 'owner') NOT NULL DEFAULT 'user';

