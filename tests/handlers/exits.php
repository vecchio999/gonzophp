<?php

// HEAD must stay empty even when a handler exits.
header('X-Handler: exits');
echo 'exits';
exit;
