USE barber_shop;
START TRANSACTION;

INSERT INTO barbers (name, specialties, is_active)
SELECT seed.name, seed.specialties, 1
FROM (
    SELECT 'Alex Mercer' AS name, 'Classic scissor cuts, side parts, Ivy League' AS specialties UNION ALL
    SELECT 'Marco Reyes', 'Skin fades, crew cuts, buzz cuts' UNION ALL
    SELECT 'Ethan Brooks', 'Pompadours, quiffs, slick backs' UNION ALL
    SELECT 'Noah Bennett', 'Textured crops, French crops, Caesar cuts' UNION ALL
    SELECT 'Kai Santos', 'Burst fades, drop fades, modern mullets' UNION ALL
    SELECT 'Luca Romano', 'Tapers, comb overs, classic styling' UNION ALL
    SELECT 'Jordan Blake', 'Afro shape-ups, flat tops, fades' UNION ALL
    SELECT 'Milo Carter', 'Undercuts, faux hawks, textured styles' UNION ALL
    SELECT 'Rafael Cruz', 'Low fades, mid fades, beard detailing' UNION ALL
    SELECT 'Theo Mitchell', 'Long scissor cuts, layered cuts, modern styles'
) AS seed
LEFT JOIN barbers existing ON existing.name = seed.name
WHERE existing.id IS NULL;

INSERT INTO services (name, description, price, duration_minutes, buffer_minutes, is_active)
SELECT seed.name, seed.description, seed.price, seed.duration_minutes, seed.buffer_minutes, 1
FROM (
    SELECT 'Classic Scissor Cut' AS name, 'A timeless scissor cut shaped to suit you.' AS description, 30.00 AS price, 35 AS duration_minutes, 5 AS buffer_minutes UNION ALL
    SELECT 'Buzz Cut', 'A clean, even clipper cut in your preferred length.', 22.00, 25, 5 UNION ALL
    SELECT 'Crew Cut', 'Short sides with a neat, slightly longer top.', 26.00, 30, 5 UNION ALL
    SELECT 'Ivy League', 'A polished crew cut with enough length to part and style.', 30.00, 35, 5 UNION ALL
    SELECT 'Classic Side Part', 'A traditional side-parted cut with clean detailing.', 32.00, 40, 5 UNION ALL
    SELECT 'Pompadour', 'A shaped pompadour with tapered sides and styled volume.', 38.00, 45, 5 UNION ALL
    SELECT 'Quiff', 'A modern quiff with a textured, lifted finish.', 36.00, 40, 5 UNION ALL
    SELECT 'French Crop', 'A textured crop with a short fringe and tidy sides.', 32.00, 35, 5 UNION ALL
    SELECT 'Caesar Cut', 'A short cut with a forward fringe and even texture.', 28.00, 30, 5 UNION ALL
    SELECT 'Taper Fade', 'A gradual taper around the neckline and sideburns.', 32.00, 35, 5 UNION ALL
    SELECT 'Low Fade', 'A low fade blended neatly around the ears and neckline.', 34.00, 40, 5 UNION ALL
    SELECT 'Mid Fade', 'A balanced mid-height fade with a clean blend.', 36.00, 40, 5 UNION ALL
    SELECT 'High Fade', 'A sharp high fade with a crisp, blended finish.', 38.00, 40, 5 UNION ALL
    SELECT 'Skin Fade', 'A close skin fade blended into your chosen top style.', 40.00, 45, 5 UNION ALL
    SELECT 'Burst Fade', 'A curved burst fade around the ears with a shaped finish.', 40.00, 45, 5 UNION ALL
    SELECT 'Drop Fade', 'A fade that drops behind the ear for a contoured profile.', 40.00, 45, 5 UNION ALL
    SELECT 'Undercut', 'Distinctive short sides with a longer disconnected top.', 36.00, 40, 5 UNION ALL
    SELECT 'Textured Crop', 'A contemporary textured crop with tailored sides.', 34.00, 40, 5 UNION ALL
    SELECT 'Slick Back', 'A longer top shaped and finished for a classic slick-back look.', 38.00, 45, 5 UNION ALL
    SELECT 'Modern Mullet', 'A modern mullet shape with blended sides and textured length.', 42.00, 50, 5 UNION ALL
    SELECT 'Faux Hawk', 'A wearable faux hawk with clean tapered sides.', 36.00, 40, 5 UNION ALL
    SELECT 'Comb Over Fade', 'A defined comb-over top paired with a clean fade.', 38.00, 45, 5 UNION ALL
    SELECT 'Flat Top', 'A structured flat top with carefully shaped sides.', 38.00, 45, 5 UNION ALL
    SELECT 'Afro Shape-Up', 'A shaped afro with a clean line-up and balanced outline.', 38.00, 45, 5
) AS seed
LEFT JOIN services existing ON existing.name = seed.name
WHERE existing.id IS NULL;

INSERT INTO barber_schedules (barber_id, day_of_week, start_time, end_time)
SELECT b.id, days.day_of_week, '08:00:00', '22:00:00'
FROM barbers b
JOIN (
    SELECT 'Alex Mercer' AS name UNION ALL SELECT 'Marco Reyes' UNION ALL
    SELECT 'Ethan Brooks' UNION ALL SELECT 'Noah Bennett' UNION ALL
    SELECT 'Kai Santos' UNION ALL SELECT 'Luca Romano' UNION ALL
    SELECT 'Jordan Blake' UNION ALL SELECT 'Milo Carter' UNION ALL
    SELECT 'Rafael Cruz' UNION ALL SELECT 'Theo Mitchell'
) AS seed ON seed.name = b.name
CROSS JOIN (
    SELECT 1 AS day_of_week UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL
    SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6
) AS days
LEFT JOIN barber_schedules existing
    ON existing.barber_id = b.id AND existing.day_of_week = days.day_of_week
WHERE existing.id IS NULL;

UPDATE barber_schedules s
JOIN barbers b ON b.id = s.barber_id
SET s.start_time = '08:00:00', s.end_time = '22:00:00'
WHERE b.name IN ('Alex Mercer','Marco Reyes','Ethan Brooks','Noah Bennett','Kai Santos','Luca Romano','Jordan Blake','Milo Carter','Rafael Cruz','Theo Mitchell');

COMMIT;