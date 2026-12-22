INSERT IGNORE INTO accounts (id,name,email,plan,usage_gb,billing_date) VALUES
('ava','Ava Morgan','ava@example.com','plus',186.40,DATE_ADD(UTC_DATE(),INTERVAL 18 DAY)),
('liam','Liam Chen','liam@example.com','starter',82.10,DATE_ADD(UTC_DATE(),INTERVAL 3 DAY)),
('maya','Maya Patel','maya@example.com','pro',1320.00,DATE_SUB(UTC_DATE(),INTERVAL 4 DAY));
