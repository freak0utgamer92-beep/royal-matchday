<?php
/** Bounded token tree, shared validation rules for published content and editor preview. */
class CommunityForumBBCode {
    public static function parse($text,$depth=16,$aliases=array()) {
        $root=(object)array('tag'=>'root','attrs'=>array(),'children'=>array());$stack=array($root);
        $parts=preg_split('/(\[\/?(?:[a-z][a-z0-9]*|\*)(?:[^\]\r\n]{0,400})\])/i',(string)$text,-1,PREG_SPLIT_DELIM_CAPTURE|PREG_SPLIT_NO_EMPTY);
        $literal=false;
        foreach($parts as $part){$node=$stack[count($stack)-1];
            if($literal&&strtolower($part)!=='[/code]'){$node->children[]=$part;continue;}
            if(!preg_match('/^\[(\/)?([a-z][a-z0-9_]*|\*)(.*)\]$/i',$part,$m)){$node->children[]=$part;continue;}
            $tag=strtolower($m[2]);$tag=$aliases[$tag]??$tag;if(!in_array($tag,CommunityForumEditorConfig::tags(),true)){$node->children[]=$part;continue;}
            if(!empty($m[1])){if($tag==='list'&&$node->tag==='*'){array_pop($stack);$node=$stack[count($stack)-1];}if(count($stack)>1&&$node->tag===$tag){array_pop($stack);$literal=false;}else $node->children[]=$part;continue;}
            if($tag==='*'&&$node->tag==='*'){array_pop($stack);$node=$stack[count($stack)-1];}
            if($tag==='*'&&$node->tag!=='list'){$node->children[]=$part;continue;}
            if(count($stack)>=$depth){$node->children[]=$part;continue;}
            $attrs=array();$tail=trim($m[3]);
            if(preg_match('/^=\s*("[^"]*"|\x27[^\x27]*\x27|[^\s]+)(.*)$/s',$tail,$a)){$attrs['value']=trim($a[1],"\"'");$tail=$a[2];}
            preg_match_all('/([a-z_]+)\s*=\s*("[^"]*"|\x27[^\x27]*\x27|[^\s]+)/i',$tail,$pairs,PREG_SET_ORDER);
            foreach($pairs as $pair)$attrs[strtolower($pair[1])]=trim($pair[2],"\"'");
            $child=(object)array('tag'=>$tag,'attrs'=>$attrs,'children'=>array());$node->children[]=$child;
            if(!in_array($tag,array('attach','smiley'),true)){$stack[]=$child;$literal=$tag==='code';}
        }
        return $root;
    }
    private static function encode($n){if(is_string($n))return $n;$body='';foreach($n->children as $child)$body.=self::encode($child);if($n->tag==='root')return $body;$head='['.$n->tag;foreach($n->attrs as $key=>$value)$head.=($key==='value'?'=':' '.$key.'=').'"'.str_replace(array('"',']',"\r","\n"),'',(string)$value).'"';return $head.']'.$body.(in_array($n->tag,array('attach','smiley'),true)?'':'[/'.$n->tag.']');}
    public static function normalizeAliases($body,$aliases){return $aliases?self::encode(self::parse($body,16,$aliases)):$body;}
    public static function walk($node,$callback,$depth=0) {if(is_string($node))return;call_user_func($callback,$node,$depth);foreach($node->children as $child)self::walk($child,$callback,$depth+($node->tag==='quote'?1:0));}
    public static function ids($text,$tag){$ids=array();self::walk(self::parse($text),function($n)use(&$ids,$tag){if($n->tag===$tag){$id=(int)($n->attrs['value']??0);if($id>0)$ids[$id]=$id;}});return array_values($ids);}
    public static function publicImageUrl($url) {
        if(!filter_var($url,FILTER_VALIDATE_URL))return false;$p=parse_url($url);
        if(strtolower($p['scheme']??'')!=='https'||isset($p['user'])||isset($p['pass'])||(isset($p['port'])&&(int)$p['port']!==443))return false;
        $host=strtolower($p['host']??'');
        if(!$host||strpos($host,'.')===false||preg_match('/(^|\.)(localhost|local|internal|test|invalid)$/i',$host))return false;
        if(filter_var($host,FILTER_VALIDATE_IP))return (bool)filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE);
        // No remote resource is downloaded by PHP; this avoids SSRF entirely.
        return (bool)preg_match('/^[a-z0-9.-]+$/i',$host);
    }
    public static function validate($body,$cfg) {
        if(mb_strlen($body)>$cfg['max_length'])throw new InvalidArgumentException('Maximal '.$cfg['max_length'].' Zeichen.');
        self::walk(self::parse($body),function($n,$quoteDepth)use($cfg){
            if($n->tag==='root')return;
            if(!in_array($n->tag,$cfg['allowed_tags'],true))throw new InvalidArgumentException('Dieses Format ist deaktiviert: '.$n->tag);
            $flags=array('quote'=>'quotes','spoiler'=>'spoilers','table'=>'tables','tr'=>'tables','td'=>'tables','th'=>'tables','code'=>'code','mention'=>'mentions','smiley'=>'custom_smileys','img'=>'external_images');
            if(isset($flags[$n->tag])&&!$cfg[$flags[$n->tag]])throw new InvalidArgumentException('Diese Inhaltsfunktion ist deaktiviert.');
            if($n->tag==='quote'&&$quoteDepth>=$cfg['quote_depth'])throw new InvalidArgumentException('Zu viele verschachtelte Zitate.');
            if($n->tag==='img'){ $url=implode('',array_filter($n->children,'is_string'));if(!self::publicImageUrl($url))throw new InvalidArgumentException('Nur öffentliche HTTPS-Bildadressen ohne Zugangsdaten sind erlaubt.'); }
        });
        if(count(self::ids($body,'mention'))>$cfg['mention_limit'])throw new InvalidArgumentException('Zu viele Erwähnungen in einem Beitrag.');
    }
}
