<?php
// The bulletin directories have no listing: send visitors to the file
// list on the landing page (web/index.php).
header('Location: /#files', true, 302);
