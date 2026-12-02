<?php
// Directory listing is disabled for uploaded photos.
http_response_code(403);
exit('Forbidden');
