USE barber_shop;

ALTER TABLE services
    ADD COLUMN buffer_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER duration_minutes;

CREATE TABLE recurring_series (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    cadence ENUM('weekly', 'biweekly') NOT NULL,
    ends_on DATE NOT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_recurrence_creator FOREIGN KEY (created_by) REFERENCES users (id)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;

ALTER TABLE appointments
    ADD COLUMN recurrence_series_id BIGINT UNSIGNED NULL AFTER created_by,
    ADD CONSTRAINT fk_appointment_recurrence FOREIGN KEY (recurrence_series_id) REFERENCES recurring_series (id)
        ON UPDATE CASCADE ON DELETE SET NULL;

CREATE TABLE walk_in_queue (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    customer_name VARCHAR(120) NOT NULL,
    customer_phone VARCHAR(40) NOT NULL DEFAULT '',
    service_id BIGINT UNSIGNED NOT NULL,
    preferred_barber_id BIGINT UNSIGNED NULL,
    status ENUM('waiting', 'scheduled', 'served', 'cancelled') NOT NULL DEFAULT 'waiting',
    appointment_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_walk_in_queue_status_created (status, created_at),
    CONSTRAINT fk_walkin_service FOREIGN KEY (service_id) REFERENCES services (id) ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_walkin_barber FOREIGN KEY (preferred_barber_id) REFERENCES barbers (id) ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT fk_walkin_appointment FOREIGN KEY (appointment_id) REFERENCES appointments (id) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB;
