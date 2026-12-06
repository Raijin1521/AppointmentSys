CREATE TABLE IF NOT EXISTS appointment_payments (
	id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
	appointment_id BIGINT UNSIGNED NOT NULL,
	payment_type ENUM('deposit', 'balance', 'full') NOT NULL,
	payment_method ENUM('demo_wallet', 'demo_card', 'demo_auto') NOT NULL,
	amount DECIMAL(10, 2) NOT NULL,
	reference_code VARCHAR(32) NOT NULL,
	status ENUM('paid', 'refunded') NOT NULL DEFAULT 'paid',
	created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
	refunded_at TIMESTAMP NULL DEFAULT NULL,
	PRIMARY KEY (id),
	UNIQUE KEY uq_appointment_payment_type (appointment_id, payment_type),
	UNIQUE KEY uq_appointment_payment_reference (reference_code),
	CONSTRAINT fk_appointment_payment_appointment FOREIGN KEY (appointment_id) REFERENCES appointments (id)
		ON UPDATE CASCADE ON DELETE CASCADE,
	CHECK (amount > 0)
) ENGINE=InnoDB;

INSERT IGNORE INTO appointment_payments
    (appointment_id, payment_type, payment_method, amount, reference_code, status, created_at, refunded_at)
SELECT appointment_id, 'deposit', payment_method, amount, reference_code, status, created_at, refunded_at
FROM appointment_deposits;

CREATE TABLE IF NOT EXISTS appointment_automation (
	id TINYINT UNSIGNED NOT NULL,
	enabled_at DATETIME NOT NULL,
	PRIMARY KEY (id),
	CHECK (id = 1)
) ENGINE=InnoDB;

INSERT IGNORE INTO appointment_automation (id, enabled_at) VALUES (1, CURRENT_TIMESTAMP);
