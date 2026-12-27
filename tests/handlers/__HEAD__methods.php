<?php

// The response body is suppressed, so identify this handler with a header.
header('X-Handler: methods-head');
echo 'methods-head';
