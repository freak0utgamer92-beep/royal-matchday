<?php
class ClubGroundResearchRetryException extends RuntimeException {
 public int $nextAt;public int $http;
 public function __construct(string $message,int $nextAt=0,int $http=0){parent::__construct($message);$this->nextAt=$nextAt;$this->http=$http;}
}
