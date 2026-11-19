<?php
try { $pdo = new PDO("mysql:host=localhost;dbname=samfarm_db", "root", ""); echo "Conectado OK\n"; $stmt = $pdo->query("SHOW TABLES"); while ($row = $stmt->fetch(PDO::FETCH_NUM)) { echo $row[0] . PHP_EOL; } } catch (Exception $e) { echo "Error: " . $e->getMessage() . PHP_EOL; }
