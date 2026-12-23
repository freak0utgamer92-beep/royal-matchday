<?php
/** One clock projection, recorded with each event. Raw engine minute is never rewritten. */
final class MatchClockService {
    public static function at($minute,array $clock,$shootout=false) {
        $m=(int)$minute;$first=max(0,(int)($clock['first_added']??0));
        $regular=max(90+$first,(int)($clock['regular_end']??0));
        $extraFirst=max(0,(int)($clock['extra_first_added']??0));
        $period='first';$label=(string)$m;
        if($shootout){$period='shootout';$label='Elfmeterschießen';}
        elseif($m<=45){}
        elseif($m<=45+$first){$period='first_added';$label='45+'.($m-45);}
        elseif($m<=90+$first){$period='second';$label=(string)($m-$first);}
        elseif($m<=$regular){$period='second_added';$label='90+'.($m-90-$first);}
        else {
            $e=$m-$regular;
            if($e<=15){$period='extra_first';$label=(string)(90+$e);}
            elseif($e<=15+$extraFirst){$period='extra_first_added';$label='105+'.($e-15);}
            elseif($e<=30+$extraFirst){$period='extra_second';$label=(string)(90+$e-$extraFirst);}
            else {$period='extra_second_added';$label='120+'.($e-30-$extraFirst);}
        }
        return array('raw_minute'=>$m,'label'=>$label,'period'=>$period,'boundaries'=>$clock);
    }
    public static function snapshot(SimulationMatch $match) {
        return self::at($match->minute,array('first_added'=>(int)$match->firstHalfStoppageMinutes,
            'regular_end'=>(int)$match->regularTimeEndMinute,'extra_first_added'=>(int)$match->extraFirstHalfStoppageMinutes),
            !empty($match->isPenaltyShootout));
    }
}
