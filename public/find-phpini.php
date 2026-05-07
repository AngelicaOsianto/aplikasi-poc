<?php
echo "<h2>PHP Configuration</h2>";
echo "<strong>Loaded Configuration File:</strong> " . php_ini_loaded_file();
echo "<br><br>";
echo "<strong>max_execution_time:</strong> " . ini_get('max_execution_time') . " seconds";
echo "<br>";
echo "<strong>memory_limit:</strong> " . ini_get('memory_limit');
echo "<br><br>";
phpinfo();