<?php

final class FmtvKnockoutDraw {
    /** Adjacent seeded ranks can meet only their corresponding adjacent unseeded ranks. */
    public static function playoffs(array $ranked): array {
        $pairs=[];
        for ($group=0;$group<4;$group++) {
            $seed=[$ranked[8+$group*2],$ranked[9+$group*2]];
            $challenger=[$ranked[22-$group*2],$ranked[23-$group*2]];
            shuffle($challenger);
            foreach ($seed as $position=>$club) $pairs[]=[$challenger[$position],$club];
        }
        return $pairs;
    }

    public static function roundOfSixteen(array $ranked,array $winners): array {
        $pairs=[];
        for ($group=3;$group>=0;$group--) {
            $challenger=[$winners[$group*2],$winners[$group*2+1]];
            shuffle($challenger);
            $rank=2*(3-$group);
            $pairs[]=[$challenger[0],$ranked[$rank]];
            $pairs[]=[$challenger[1],$ranked[$rank+1]];
        }
        // Keep the two sides of the bracket separate in fixture order.
        return [$pairs[0],$pairs[6],$pairs[2],$pairs[4],$pairs[1],$pairs[7],$pairs[3],$pairs[5]];
    }

    public static function bracket(array $winners): array {
        return array_map('array_reverse',array_chunk($winners,2));
    }
}