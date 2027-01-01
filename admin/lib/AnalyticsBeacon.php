<?php
// Analitik + hiz beacon enjeksiyonu: yayinlanan sayfalara hafif, bagimsiz bir
// betik ekler. Sayfa acilisinda path + referrer + utm_source (track.php), sayfa
// kapanirken LCP/CLS/INP (vitals.php) sendBeacon ile gonderilir.
declare(strict_types=1);

final class AnalyticsBeacon
{
    public const ASSET = 'assets/js/hayos-track.js';

    public static function tag(string $version = '', bool $notFound = false): string
    {
        $suffix = $version !== '' ? '?v=' . rawurlencode($version) : '';
        return '<script src="/' . self::ASSET . $suffix . '"' . ($notFound ? ' data-404="1"' : '') . ' defer></script>';
    }

    /** @return array{written:bool,pages:int,endpoint:string,vitals_endpoint:string} */
    public static function inject(string $releasePath, bool $enabled, string $adminHost = ''): array
    {
        $root = realpath($releasePath);
        if (!$enabled || $root === false || !is_dir($root)) return ['written' => false, 'pages' => 0, 'endpoint' => '', 'vitals_endpoint' => ''];

        $host = trim($adminHost);
        $host = (string)preg_replace('#^https?://#i', '', $host);
        $host = rtrim($host, '/');
        $base = $host !== '' ? 'https://' . $host : '';
        $endpoint = $base . '/admin/api/track.php';
        $vitalsEndpoint = $base . '/admin/api/vitals.php';

        $js = str_replace(
            ['__ENDPOINT__', '__VITALS_ENDPOINT__'],
            [(string)json_encode($endpoint, JSON_UNESCAPED_SLASHES), (string)json_encode($vitalsEndpoint, JSON_UNESCAPED_SLASHES)],
            self::JS
        );
        $asset = $root . '/' . self::ASSET;
        $dir = dirname($asset);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) return ['written' => false, 'pages' => 0, 'endpoint' => $endpoint, 'vitals_endpoint' => $vitalsEndpoint];
        @file_put_contents($asset, $js, LOCK_EX);
        @chmod($asset, 0644);
        $tag = self::tag(substr(hash('sha256', $js), 0, 12));

        $pages = 0;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'html') continue;
            $rel = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
            if (preg_match('#(^|/)(assets|blocks|\\.)#', $rel)) continue;
            // 404 sayfasina ayri beacon: kayip URL bildirimi (event=404).
            if ($rel === '404.html') {
                $html404 = (string)@file_get_contents($file->getPathname());
                if ($html404 === '' || str_contains($html404, 'hayos-track.js') || !preg_match('/<html[\s>]/i', $html404)) continue;
                $tag404 = self::tag(substr(hash('sha256', $js), 0, 12), true);
                if (preg_match('#</body>#i', $html404)) $html404 = (string)preg_replace('#</body>#i', $tag404 . '</body>', $html404, 1);
                elseif (preg_match('#</html>#i', $html404)) $html404 = (string)preg_replace('#</html>#i', $tag404 . '</html>', $html404, 1);
                else $html404 .= "\n" . $tag404;
                @file_put_contents($file->getPathname(), $html404, LOCK_EX);
                $pages++;
                continue;
            }
            $html = (string)@file_get_contents($file->getPathname());
            if (!preg_match('/<html[\s>]/i', $html) || str_contains($html, 'hayos-track.js')) continue;
            if (preg_match('#</body>#i', $html)) {
                $html = (string)preg_replace('#</body>#i', $tag . '</body>', $html, 1);
            } elseif (preg_match('#</html>#i', $html)) {
                $html = (string)preg_replace('#</html>#i', $tag . '</html>', $html, 1);
            } else {
                $html .= "\n" . $tag;
            }
            @file_put_contents($file->getPathname(), $html, LOCK_EX);
            $pages++;
        }
        return ['written' => true, 'pages' => $pages, 'endpoint' => $endpoint, 'vitals_endpoint' => $vitalsEndpoint];
    }

    private const JS = <<<'JS'
(function(){
  try{
    var p=location.pathname||'/';
    var sc=document.currentScript||null;
    var is404=!!(sc&&sc.getAttribute&&sc.getAttribute('data-404')==='1');
    if(p.charAt(0)!=='/')return;
    var q=new URLSearchParams(location.search);
    var trackUrl=__ENDPOINT__, vitalsUrl=__VITALS_ENDPOINT__;
    function send(url,obj){
      var body=JSON.stringify(obj);
      try{
        if(navigator.sendBeacon&&typeof Blob!=='undefined'){navigator.sendBeacon(url,new Blob([body],{type:'text/plain'}));return;}
        if(window.fetch){fetch(url,{method:'POST',headers:{'Content-Type':'text/plain'},body:body,keepalive:true}).catch(function(){});}
      }catch(e){}
    }
    if(is404){send(trackUrl,{path:p,referrer:document.referrer||'',event:'404'});return;}
    send(trackUrl,{path:p,referrer:document.referrer||'',utm_source:q.get('utm_source')||''});
    var lcp=0,cls=0,inp=0,sent=false;
    function flush(){
      if(sent)return;sent=true;
      var m={};
      if(lcp>0)m.lcp=Math.round(lcp);
      if(cls>0)m.cls=Math.round(cls*1000)/1000;
      if(inp>0)m.inp=Math.round(inp);
      if(m.lcp||m.cls||m.inp){send(vitalsUrl,{path:p,device:(window.innerWidth||1200)<768?'mobile':'desktop',metrics:m});}
    }
    try{
      if(window.PerformanceObserver){
        new PerformanceObserver(function(l){var e=l.getEntries();var x=e[e.length-1];if(x&&x.startTime)lcp=x.startTime;}).observe({type:'largest-contentful-paint',buffered:true});
        new PerformanceObserver(function(l){l.getEntries().forEach(function(e){if(!e.hadRecentInput)cls+=e.value;});}).observe({type:'layout-shift',buffered:true});
        new PerformanceObserver(function(l){l.getEntries().forEach(function(e){if(e.duration>inp)inp=e.duration;});}).observe({type:'event',buffered:true,durationThreshold:40});
      }
    }catch(e){}
    if(document.addEventListener){document.addEventListener('visibilitychange',function(){if(document.visibilityState==='hidden')flush();});}
    if(window.addEventListener){window.addEventListener('pagehide',flush);}
    setTimeout(flush,15000);
  }catch(e){}
})();
JS;
}
