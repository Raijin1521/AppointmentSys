USE barber_shop;

ALTER TABLE barbers
    ADD COLUMN specialties VARCHAR(500) NOT NULL DEFAULT '' AFTER name;

ALTER TABLE appointments
    MODIFY status ENUM('pending', 'confirmed', 'completed', 'no_show', 'cancelled') NOT NULL DEFAULT 'pending';