(() => {
  'use strict';
  const labels={intro:'Begrüßung',mix:'Kugeln mischen',draw:'Kugel ziehen',open:'Kugel öffnen',
    club:'Verein enthüllen',pair:'Begegnung präsentieren',finish:'Abschluss'};
  const duration={intro:3,mix:2,draw:2,open:2,club:3,pair:3,finish:3};

  function cue(last,position,spacing){
    const elapsed=Math.max(0,position-Number(last?.offset_s||0));
    if(last?.kind==='ball'){
      const parts=Math.max(1,Math.floor(spacing*.19))/3;
      const index=Math.min(2,Math.floor(elapsed/parts));
      const mix=Math.floor(Number(last.seq)/2)%2===0?'mix-alt':'mix';
      return {clip:[mix,'draw','open'][index],time:elapsed-index*parts};
    }
    const alternate={candidates:'nominees',ranking:'analysis',jury:'analysis',reactions:'analysis'};
    const clip=alternate[last?.kind]||(last?.kind==='team'?'club':last?.kind||'intro');
    return {clip,time:elapsed};
  }

  const awardClips=new Set(['intro','carpet','nominees','finalists','trophy','award','analysis','finish','league-intro','golden-intro','gala-stage']);

  function player(scene,root,{ceremony=false}={}){
    const stage=document.createElement('div');
    stage.className='fmtv-film';
    stage.setAttribute('aria-hidden','true');
    const video=document.createElement('video');
    video.muted=true;
    video.defaultMuted=true;
    video.playsInline=true;
    video.preload='auto';
    const picture=document.createElement('img');
    picture.alt='';
    const gifCanvas=document.createElement('canvas');
    stage.append(video,picture,gifCanvas);
    scene.prepend(stage);
    let current='',generation=0,mode='',seconds=0,running=false,rate=1,stopped=false;
    const files=root+(ceremony?'/media/fmtv/awards/':'/media/fmtv/v2/');
    const supported=clip=>ceremony?awardClips.has(clip):Boolean(labels[clip]||clip==='mix-alt');
    let decoder=null,lastGifFrame=-1,decoding=false,loadGif=null;
    function resetGif(){
      loadGif?.abort();
      loadGif=null;
      decoder?.close();
      decoder=null;
      decoding=false;
      lastGifFrame=-1;
    }
    async function syncGif(){
      const track=decoder?.tracks.selectedTrack;
      if(!track?.frameCount||decoding)return;
      const index=Math.min(track.frameCount-1,Math.floor(seconds*8));
      if(index===lastGifFrame)return;
      const source=decoder;
      decoding=true;
      try{
        const {image}=await source.decode({frameIndex:index});
        if(decoder===source){
          gifCanvas.width=image.displayWidth;
          gifCanvas.height=image.displayHeight;
          gifCanvas.getContext('2d').drawImage(image,0,0);
          lastGifFrame=index;
          setMode('gif-frames');
        }
        image.close();
      }catch(error){
        if(decoder===source){resetGif();setMode('gif');}
      }finally{if(decoder===source)decoding=false;}
    }
    function setMode(value){mode=value;stage.dataset.media=value;}
    function syncVideo(){
      if(video.readyState<1||!Number.isFinite(video.duration))return;
      const target=video.loop&&video.duration>0?seconds%video.duration:Math.min(seconds,Math.max(0,video.duration-.08));
      video.playbackRate=rate;
      if(Math.abs(video.currentTime-target)>(running?.33:.03))video.currentTime=target;
      if(!running||(!video.loop&&seconds>=video.duration-.08))video.pause();
      else if(video.paused)video.play().catch(error=>{
        if(error.name==='NotAllowedError')video.currentTime=target;
      });
    }
    function useGif(clip,token){
      if(token!==generation)return;
      picture.onload=()=>{if(token===generation&&mode!=='gif-frames')setMode('gif');};
      picture.onerror=()=>{if(token===generation)setMode('graphic');};
      const url=files+clip+'.gif';
      picture.src=url;
      if(typeof ImageDecoder!=='function')return;
      loadGif=new AbortController();
      fetch(url,{signal:loadGif.signal}).then(async response=>{
        if(!response.ok)return;
        const data=await response.arrayBuffer();
        if(token!==generation)return;
        decoder=new ImageDecoder({data,type:'image/gif'});
        await decoder.tracks.ready;
        if(token===generation)syncGif();
      }).catch(()=>{});
    }
    function show(clip,profile,time,playing,speed){
      seconds=time;running=playing;rate=speed;
      const key=[clip,profile?.format,profile?.gif,profile?.presenter,profile?.version].join(':');
      if(key!==current){
        current=key;
        stage.dataset.clip=clip;
        video.loop=clip==='gala-stage';
        resetGif();
        const token=++generation;
        clearTimeout(timeout);
        video.pause();
        video.onloadeddata=null;
        video.onerror=null;
        video.removeAttribute('src');
        video.load();
        picture.onload=null;
        picture.onerror=null;
        picture.removeAttribute('src');
        setMode('graphic');
        if(!supported(clip)||profile?.presenter===false||(!ceremony&&profile?.version!==2))return;
        if(!ceremony&&profile.format==='gif'){useGif(clip,token);return;}
        const fallback=()=>{
          if(token!==generation||mode==='gif')return;
          clearTimeout(timeout);
          video.pause();
          video.onloadeddata=null;
          if(!ceremony&&profile?.gif)useGif(clip,token);
          else setMode('graphic');
        };
        video.onerror=fallback;
        video.onloadeddata=()=>{
          if(token!==generation)return;
          clearTimeout(timeout);
          setMode('video');
          syncVideo();
        };
        video.src=files+clip+'.webm';
        timeout=setTimeout(fallback,2600);
      }
      if(mode==='video')syncVideo();
      else if(decoder)syncGif();
    }
    let timeout;
    let preload=null;
    const warmed=new Set();
    function warm(clip,profile){
      if(!supported(clip)||(!ceremony&&profile?.version!==2)||profile?.presenter===false||navigator.connection?.saveData)return;
      const resource=files+clip+(!ceremony&&profile.format==='gif'?'.gif':'.webm');
      if(warmed.has(resource))return;
      warmed.add(resource);
      preload?.remove();
      preload=document.createElement('link');
      preload.rel='prefetch';
      preload.href=resource;
      document.head.append(preload);
    }
    return {show,warm,stop(){
      if(stopped)return;
      stopped=true;
      preload?.remove();
      ++generation;
      resetGif();
      clearTimeout(timeout);
      video.pause();
      video.removeAttribute('src');
      video.load();
      picture.removeAttribute('src');
    }};
  }

  function narration(last,show,participants,state){
    if(!last || state==='scheduled')return '';
    const data=last.payload;
    switch(last.kind){
      case 'intro': return 'Willkommen bei fmTV. Heute ziehen wir '+show.competition+', '+show.round_name+
        (participants?' mit '+participants+' Vereinen.':'.');
      case 'ball': return 'Die nächste Kugel wird gezogen.';
      case 'club': return (data.side==='home'?'Das Heimteam: ':'Das Auswärtsteam: ')+data.club.name+'.';
      case 'team': return 'Die Gegner von '+data.club.name+' stehen fest.';
      case 'pair': return data.home.name+' empfängt '+data.away.name+'.';
      case 'finish': return 'Die Auslosung ist beendet. Danke fürs Zuschauen.';
      default: return '';
    }
  }

  function audio(){
    let context=null;
    let ready=Promise.resolve(false);
    let voice=null, master=null, volumeLevel=.65;
    const synth=window.speechSynthesis;
    synth?.getVoices();
    const channels=new Map();
    const musicCue=[196,247,294,392].map((hz,i)=>[i*.16,hz,.055,.39]);
    const ballEffect=[[0,160,.07,.12],[.12,113,.04,.09]];
    function unlock(){
      const Audio=window.AudioContext||window.webkitAudioContext;
      if(!Audio)return;
      try{
        if(!context){
          context=new Audio();
          master=context.createGain();
          master.gain.value=volumeLevel;
          master.connect(context.destination);
        }
        ready=context.resume().then(()=>context.state==='running',()=>false);
      }catch{
        ready=Promise.resolve(false);
      }
    }
    async function notes(channel,tune,wave='sine'){
      if(!context)return false;
      let output=channels.get(channel);
      if(!output){
        output=context.createGain();
        output.connect(master);
        channels.set(channel,output);
      }
      if(!await ready)return false;
      if(channels.get(channel)!==output)return true;
      for(const [delay,hz,volume,length] of tune){
        const t=context.currentTime+delay;
        const tone=context.createOscillator(),gain=context.createGain();
        tone.type=wave;
        tone.frequency.value=hz;
        gain.gain.setValueAtTime(.001,t);
        gain.gain.exponentialRampToValueAtTime(volume,t+.02);
        gain.gain.exponentialRampToValueAtTime(.001,t+length);
        tone.connect(gain);gain.connect(output);
        tone.onended=()=>{tone.disconnect();gain.disconnect();};
        tone.start(t);tone.stop(t+length+.01);
      }
      return true;
    }
    function setVolume(level){
      volumeLevel=Math.max(0,Math.min(1,level));
      if(master)master.gain.setTargetAtTime(volumeLevel,context.currentTime,.04);
    }
    function ceremonySound(last,settings,golden){
      const offset=golden?0:2;
      const tones=(steps,velocity=.034,length=1.5,spacing=.16)=>
        steps.map((note,index)=>[index*spacing,440*2**((note+offset)/12),velocity,length]);
      if(settings.music){
        if(last.kind==='intro')notes('music',tones([-24,-17,-12,-8,-5,0,4],.045,2.25,.25),'triangle');
        if(last.kind==='carpet')notes('music',tones([-31,-24,-17,-14],.018,3,.75));
        if(last.kind==='trophy')notes('music',tones([-19,-12,-7,0],.033,1.8,.24));
        if(last.kind==='suspense')notes('music',tones([-36,-36,-35,-35,-35],.045,.59,.65),'triangle');
        if(last.kind==='award'&&last.payload?.winner){
          const special=last.payload.code==='ballon_dor';
          notes('music',tones(special?[-24,-12,-5,0,4,7,12]:[-17,-10,-5,2],.062,2,.13),'triangle');
        }
        if(['finish','credits'].includes(last.kind))notes('music',tones([0,-5,-8,-12],.033,2.2,.19));
      }
      if(settings.effects){
        if(['category','ranking','finalists'].includes(last.kind))notes('effects',tones([-31,-26,-20],.04,.34,.075),'triangle');
      }
    }
    function voiceOver(text,speed){
      const local=synth?.getVoices().find(v=>v.localService&&v.lang.toLowerCase().startsWith('de'));
      if(!local||!text)return false;
      stop('voice');
      voice=new SpeechSynthesisUtterance(text);
      voice.voice=local;
      voice.lang=local.lang;
      voice.rate=Math.min(speed,1.55);
      synth.speak(voice);
      return true;
    }
    function stop(channel){
      if(channel==='voice'&&voice){synth.cancel();voice=null;}
      channels.get(channel)?.disconnect();
      channels.delete(channel);
    }
    function silence(){stop('voice');stop('music');stop('effects');}
    return {unlock,stop,silence,volume:setVolume,close(){silence();if(context&&context.state!=='closed')context.close().catch(()=>{});},
      sample(channel,text,speed){
        if(channel==='voice')return voiceOver(text||'Die Moderation ist eingeschaltet.',speed);
        unlock();
        return notes(channel,channel==='music'?musicCue:ballEffect);
      },
      event(last,text,settings,speed,ceremony){
        if(settings.voice)voiceOver(text,speed);
        if(ceremony){ceremonySound(last,settings,ceremony.golden);return;}
        if(settings.music&&['intro','finish'].includes(last.kind))notes('music',musicCue);
        if(settings.music&&last.kind==='trophy')notes('music',[[0,130.81,.035,1.3],[.25,196,.025,1.4],[.65,261.63,.02,1.4]]);
        if(settings.music&&last.kind==='award')notes('music',[[0,261.63,.047,.8],[.16,329.63,.033,.85],[.30,392,.043,1.1],[.55,523.25,.04,1.4]]);
        if(settings.music&&last.kind==='ball')notes('music',[[0,98,.035,.75],[.3,147,.027,.68],[.62,196,.028,.44]]);
        if(settings.effects){
          if(last.kind==='ball')notes('effects',ballEffect);
          if(last.kind==='club'||last.kind==='team')notes('effects',[[0,392,.075,.24]]);
          if(last.kind==='pair')notes('effects',[[0,440,.07,.2],[.12,587,.06,.34]]);
        }
      }};
  }
  function ceremonyLoop(source,onFailure){
    const player=new Audio();
    player.loop=true;
    player.preload='none';
    player.src=source;
    let wanted=false,revision=0;
    function sync(enabled){
      if(enabled===wanted)return;
      wanted=enabled;
      const request=++revision;
      if(!enabled){player.pause();return;}
      player.play().catch(()=>{
        if(request!==revision)return;
        onFailure();
      });
    }
    player.addEventListener('error',()=>{
      if(!wanted)return;
      revision++;
      onFailure();
    });
    return {sync,
      prepare(){player.preload='auto';},
      rewind(){player.currentTime=0;},
      volume(level){player.volume=level;},
      close(){sync(false);player.removeAttribute('src');player.load();}
    };
  }
  const ceremonyMusic=(root,golden,onFailure)=>ceremonyLoop(
    root+'/media/fmtv/ceremony-2/'+(golden?'golden':'league')+'-music.mp3',onFailure);
  const ceremonyApplause=(root,onFailure)=>ceremonyLoop(root+'/media/fmtv/ceremony-2/applause.mp3',onFailure);
  window.FmtvMedia={labels,duration,cue,player,narration,audio,ceremonyMusic,ceremonyApplause};
})();
