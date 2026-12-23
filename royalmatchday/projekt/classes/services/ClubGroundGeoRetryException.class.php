<?php
/** A scheduled, persisted retry; never sleeps inside a web request. */
class ClubGroundGeoRetryException extends RuntimeException {
 public $nextAt,$exhausted,$httpStatus,$reason,$service;
 public function __construct($message,$nextAt=0,$exhausted=false,$httpStatus=0,$reason='',$service=''){parent::__construct($message);$this->nextAt=(int)$nextAt;$this->exhausted=(bool)$exhausted;$this->httpStatus=(int)$httpStatus;$this->reason=$reason;$this->service=$service;}
}
