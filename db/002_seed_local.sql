-- ============================================================
--  ERMS — Event Registration Management System
--  002_seed_local.sql — Local Development Seed Data
--
--  Run this AFTER 001_schema.sql on your local machine only.
--  !! NEVER import this on a production server !!
--
--  What this inserts:
--    • 6 event categories
--    • 1 admin account
--    • 1 organizer account
--    • 3 student accounts
--    • 6 sample events (future-dated from import time)
--    • 8 sample registrations
--
--  All test passwords:  Test@1234
--  Admin login URL:     http://localhost/erms-deploy/admin/login.php?key=erms-dev-2026
--  Organizer login:     http://localhost/erms-deploy/login.php?mode=organizer
--  Student login:       http://localhost/erms-deploy/login.php
--
--  Safe to re-run — INSERT IGNORE skips rows that already exist.
-- ============================================================

SET NAMES utf8mb4;
SET time_zone          = '+08:00';
SET foreign_key_checks = 0;


-- ============================================================
--  SEED: Event Categories
-- ============================================================
INSERT IGNORE INTO `event_categories` (`category_name`, `description`) VALUES
  ('Academic',    'Seminars, lectures, and academic competitions'),
  ('Sports',      'Athletic events, tournaments, and fitness activities'),
  ('Cultural',    'Cultural shows, festivals, and arts events'),
  ('Leadership',  'Leadership training, workshops, and summits'),
  ('Technology',  'Tech talks, hackathons, and IT workshops'),
  ('Community',   'Outreach programs and community service events');


-- ============================================================
--  SEED: Test Accounts
--
--  Password hash: password_hash('Test@1234', PASSWORD_BCRYPT, ['cost'=>12])
--  All accounts use the same hash for convenience.
--
--  !! Change or delete these before deploying to production !!
-- ============================================================

-- Admin
INSERT IGNORE INTO `users`
  (`full_name`, `student_id`, `email`, `password`, `role`, `is_active`)
VALUES (
  'ERMS Administrator',
  'ADMIN-001',
  'admin@erms.local',
  '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
  'admin',
  1
);

-- Organizer
INSERT IGNORE INTO `users`
  (`full_name`, `student_id`, `email`, `password`, `role`, `is_active`)
VALUES (
  'Juan dela Cruz',
  'ORG-001',
  'organizer@erms.local',
  '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
  'organizer',
  1
);

-- Students
INSERT IGNORE INTO `users`
  (`full_name`, `student_id`, `email`, `password`, `role`, `is_active`)
VALUES
  ('Maria Santos',   '2024-CTU-001', 'student1@erms.local',
   '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student', 1),
  ('Pedro Reyes',    '2024-CTU-002', 'student2@erms.local',
   '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student', 1),
  ('Ana Villanueva', '2024-CTU-003', 'student3@erms.local',
   '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student', 1);


-- ============================================================
--  SEED: Sample Events
--  Dates are calculated from NOW() so they are always in
--  the future no matter when you run this file.
-- ============================================================
INSERT IGNORE INTO `events`
  (`category_id`, `title`, `description`, `date_time`, `venue`,
   `max_slots`, `status`, `created_by`)
VALUES
  -- Admin-created
  (1, 'Academic Excellence Awards',
      'Annual recognition of outstanding academic performers across all departments.',
      DATE_ADD(NOW(), INTERVAL 7 DAY),
      'CTU Danao Main Auditorium', 200, 'active',
      (SELECT user_id FROM users WHERE email = 'admin@erms.local' LIMIT 1)),

  (5, 'Web Development Workshop',
      'Hands-on workshop covering HTML, CSS, JavaScript, and PHP fundamentals.',
      DATE_ADD(NOW(), INTERVAL 14 DAY),
      'CTU Danao Computer Laboratory 2', 40, 'active',
      (SELECT user_id FROM users WHERE email = 'admin@erms.local' LIMIT 1)),

  (3, 'Buwan ng Wika Cultural Festival',
      'A celebration of Filipino language and culture through performances and exhibits.',
      DATE_ADD(NOW(), INTERVAL 21 DAY),
      'CTU Danao Gymnasium', 300, 'active',
      (SELECT user_id FROM users WHERE email = 'admin@erms.local' LIMIT 1)),

  -- Organizer-created
  (4, 'Student Leadership Summit',
      'A one-day intensive summit for student leaders on campus governance and soft skills.',
      DATE_ADD(NOW(), INTERVAL 10 DAY),
      'CTU Danao Conference Room', 60, 'active',
      (SELECT user_id FROM users WHERE email = 'organizer@erms.local' LIMIT 1)),

  (6, 'Campus Clean-up Drive',
      'Join us for a community outreach and environmental awareness activity.',
      DATE_ADD(NOW(), INTERVAL 3 DAY),
      'CTU Danao Campus Grounds', 100, 'active',
      (SELECT user_id FROM users WHERE email = 'organizer@erms.local' LIMIT 1)),

  -- Draft (inactive)
  (2, 'Intramurals 2025',
      'Annual inter-department sports competition. Schedule TBA.',
      DATE_ADD(NOW(), INTERVAL 60 DAY),
      'CTU Danao Sports Complex', 500, 'inactive',
      (SELECT user_id FROM users WHERE email = 'admin@erms.local' LIMIT 1));


-- ============================================================
--  SEED: Sample Registrations
-- ============================================================
INSERT IGNORE INTO `registrations` (`user_id`, `event_id`, `status`)
VALUES
  -- student1: Academic Awards (confirmed), Web Workshop (confirmed),
  --           Leadership Summit (pending)
  ((SELECT user_id FROM users WHERE email = 'student1@erms.local'),
   (SELECT event_id FROM events WHERE title = 'Academic Excellence Awards'), 'confirmed'),
  ((SELECT user_id FROM users WHERE email = 'student1@erms.local'),
   (SELECT event_id FROM events WHERE title = 'Web Development Workshop'), 'confirmed'),
  ((SELECT user_id FROM users WHERE email = 'student1@erms.local'),
   (SELECT event_id FROM events WHERE title = 'Student Leadership Summit'), 'pending'),

  -- student2: Academic Awards (confirmed), Cultural Festival (confirmed),
  --           Campus Clean-up (confirmed)
  ((SELECT user_id FROM users WHERE email = 'student2@erms.local'),
   (SELECT event_id FROM events WHERE title = 'Academic Excellence Awards'), 'confirmed'),
  ((SELECT user_id FROM users WHERE email = 'student2@erms.local'),
   (SELECT event_id FROM events WHERE title = 'Buwan ng Wika Cultural Festival'), 'confirmed'),
  ((SELECT user_id FROM users WHERE email = 'student2@erms.local'),
   (SELECT event_id FROM events WHERE title = 'Campus Clean-up Drive'), 'confirmed'),

  -- student3: Leadership Summit (confirmed), Campus Clean-up (cancelled)
  ((SELECT user_id FROM users WHERE email = 'student3@erms.local'),
   (SELECT event_id FROM events WHERE title = 'Student Leadership Summit'), 'confirmed'),
  ((SELECT user_id FROM users WHERE email = 'student3@erms.local'),
   (SELECT event_id FROM events WHERE title = 'Campus Clean-up Drive'), 'cancelled');


SET foreign_key_checks = 1;

-- ============================================================
--  DONE. Your local database is ready.
--  Visit: http://localhost/erms-deploy/
--  Admin: http://localhost/erms-deploy/admin/login.php?key=erms-dev-2026
-- ============================================================
