USE barber_shop;

-- Use only after migrate_roles_and_barbers.sql stopped at the barber_schedules foreign-key change.
-- That failed import already created and populated barbers, so do not rerun its CREATE TABLE or INSERT statements.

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