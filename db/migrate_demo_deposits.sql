USE barber_shop;

CREATE TABLE IF NOT EXISTS appointment_deposits (
	id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
	appointment_id BIGINT UNSIGNED NOT NULL,
	service_total DECIMAL(10, 2) NOT NULL,
	amount DECIMAL(10, 2) NOT NULL,
	payment_method ENUM('demo_wallet', 'demo_card') NOT NULL,
	reference_code VARCHAR(32) NOT NULL,
	status ENUM('paid', 'refunded') NOT NULL DEFAULT 'paid',
	created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
	refunded_at TIMESTAMP NULL DEFAULT NULL,
	PRIMARY KEY (id),
	UNIQUE KEY uq_appointment_deposit_appointment (appointment_id),
	UNIQUE KEY uq_appointment_deposit_reference (reference_code),
	CONSTRAINT fk_appointment_deposit_appointment FOREIGN KEY (appointment_id) REFERENCES appointments (id)
		ON UPDATE CASCADE ON DELETE CASCADE,
	CHECK (amount > 0)
) ENGINE=InnoDB;
