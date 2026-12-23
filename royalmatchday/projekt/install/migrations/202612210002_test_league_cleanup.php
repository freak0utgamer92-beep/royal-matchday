<?php

return static function (DbConnection $db): void {
    RmdTestLeagueCleanup::apply($db);
};
