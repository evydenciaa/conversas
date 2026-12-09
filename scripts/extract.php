<?php
// Executed via stdin on the authorized host. No remote file installation.
declare(strict_types=1);
$cfg=json_decode(base64_decode($argv[1]??'',true)?:'',true,512,JSON_THROW_ON_ERROR);
if (!$cfg['release_verified'] || !$cfg['bootstrap_readonly_verified'] || empty($cfg['query_plan_verified']) || empty($cfg['timezone_verified'])) exit(2);
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=Illuminate\Support\Facades\DB::connection();
$db->useWriteConnectionWhenReading(true); // same PDO for all SELECTs; actual user must be read-only
$pdo=$db->getPdo();
$pdo->exec("SET SESSION TRANSACTION READ ONLY");
$pdo->exec("START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY");
function emit(array $x):void {echo json_encode($x,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR)."\n";}
function utc($v):?string {return $v?\Carbon\Carbon::parse($v,config('app.timezone'))->utc()->toIso8601String():null;}
function eventTime($e,array $p,$cut):string {
 $v=$p['momment']??data_get($e->payload_redacted,'momment');
 if(is_numeric($v)&&(int)$v>0){
  $r=(int)$v;$ms=$r>=100000000000000000?intdiv($r,1000000):($r>=100000000000000?intdiv($r,1000):($r>=100000000000?$r:$r*1000));
  try{$t=\Carbon\Carbon::createFromTimestampMs($ms,'UTC');if($t->year>=2000&&$t->lte($cut))return $t->toIso8601String();}catch(Throwable $ignored){}
 }
 return \Carbon\Carbon::parse($e->getRawOriginal('received_at'),'UTC')->utc()->toIso8601String();
}
function variants($p):array{
 $n=(string)$p->nationalDigits();$v=[(string)$p->e164(),$n,'55'.$n,'+55'.$n];
 if(strlen($n)===11){$old=substr($n,0,2).substr($n,3);$v=[...$v,$old,'55'.$old,'+55'.$old];}
 return array_values(array_unique($v));
}
function adHint(array $p):array{
 // Presence of a context object alone does not prove attribution. No URLs or tokens leave VPS.
 $paths=[];foreach(['referral','externalAdReply','contextInfo.externalAdReply','text.title','text.description','text.url'] as $path){if(filled(data_get($p,$path)))$paths[]=$path;}
 return $paths;
}
try {
 $cut=\Carbon\Carbon::now('UTC');
 $since=\Carbon\Carbon::parse($cfg['since'])->utc();
 $localSince=$since->copy()->setTimezone(config('app.timezone'));$localCut=$cut->copy()->setTimezone(config('app.timezone'));
 $flow=\App\Models\ProposalFlow::query()->where('slug',$cfg['flow_slug'])->sole();
 $campaigns=array_map('intval',array_keys($cfg['first_stage_by_campaign']));
 if (!in_array((int)$flow->with_name_campaign_id,$campaigns,true)||!in_array((int)$flow->without_name_campaign_id,$campaigns,true)) throw new RuntimeException('campaign mapping missing');
 $account=(int)$cfg['account_id'];
 $integration=\App\Models\IntegrationAccount::query()->with('legacyMessageInstance')->where('provider','zapi')->where('channel','whatsapp')->findOrFail($account);
 $instance=(string)$integration->legacyMessageInstance?->zapi_instance;
 if($instance==='') throw new RuntimeException('instance mapping unavailable');
 $validCustomers=array_fill_keys(app(\App\Services\Reports\NatalValidOrdersQuery::class)->getValidCustomerIds(\Carbon\CarbonImmutable::instance($localCut), (int)$cfg['season'], 'natal'),true);
 $q=\App\Models\ProviderWebhookEvent::query()->where('provider','zapi')->where('channel','whatsapp')->where('event_type','ReceivedCallback')->where('integration_account_id',$account)->where('received_at','>=',$since)->where('received_at','<=',$cut);
 $n=(clone $q)->count(); if ($n>(int)$cfg['max_events']) throw new RuntimeException('event cap exceeded');
 emit(['kind'=>'meta','as_of'=>$cut->toIso8601String(),'since'=>$since->toIso8601String(),'events'=>$n,'outbound_complete'=>(bool)$cfg['outbound_complete'],'proposal_history_complete'=>(bool)$cfg['proposal_history_complete'],'ad_phrases'=>$cfg['ad_phrases']??[],'account_id'=>$account]);
 $phones=[];$excluded=0;$unreadable=0;$emitted=0;$supplemental=0;
 $q->select(['id','integration_account_id','provider_message_id','occurred_at','received_at','processing_status','payload_redacted','payload_encrypted'])->chunkById(250,function($rows) use (&$phones,&$excluded,&$unreadable,&$emitted,$instance,$cut){
  foreach($rows as $e){
   try {$p=$e->payload_encrypted;} catch(Throwable $t){$unreadable++;continue;}
   if(!is_array($p)){$unreadable++;continue;}
   if(($p['instanceId']??null)!==$instance){$excluded++;continue;}
   if(filled($p['notification']??null)){$excluded++;continue;}
   foreach(['isGroup','isNewsletter','waitingMessage'] as $flag) if(filter_var($p[$flag]??false,FILTER_VALIDATE_BOOLEAN)){$excluded++;continue 2;}
   $raw=(string)($p['phone']??''); if(!preg_match('/^[+0-9 ()-]+$/D',$raw)){$excluded++;continue;}
   $phone=\App\Services\Proposals\ValueObjects\BrazilMobilePhone::fromProposalInput($raw);
   if(!$phone->isReady()){$excluded++;continue;}
   $number=(string)$phone->e164();$phones[$number]=true;
   $button=null;
   foreach(['buttonReply.buttonId','buttonsResponseMessage.buttonId'] as $path){$v=data_get($p,$path);if(is_string($v)&&trim($v)!==''){$button=$v;break;}}
   $text='';foreach(['text.message','image.caption','video.caption','document.caption','buttonReply.message','buttonsResponseMessage.message','listResponseMessage.title','listResponseMessage.description'] as $path){$v=data_get($p,$path);if(is_string($v)&&trim($v)!==''){$text=$v;break;}}
   if(filter_var($p['isStatusReply']??false,FILTER_VALIDATE_BOOLEAN)&&$button==='btnNatal')$button=null;
   $reference=$p['referenceMessageId']??null;
   emit(['kind'=>'message','phone'=>$number,'name'=>(string)($p['senderName']??''),'id'=>(string)$e->id,'provider_id'=>(string)$e->provider_message_id,'at'=>eventTime($e,$p,$cut),'direction'=>filter_var($p['fromMe']??false,FILTER_VALIDATE_BOOLEAN)?'out':'in','text'=>$text,'reference'=>is_string($reference)?$reference:null,'button'=>is_string($button)?$button:null,'type'=>data_get($e->payload_redacted,'message_type','unknown'),'status'=>$e->processing_status,'intent'=>filter_var($p['isStatusReply']??false,FILTER_VALIDATE_BOOLEAN)?null:data_get($e->payload_redacted,'chatbot_intent'),'ad_hints'=>adHint($p),'status_reply'=>filter_var($p['isStatusReply']??false,FILTER_VALIDATE_BOOLEAN)]);$emitted++;
  }
 });
 // One keyset traversal of the outbound window, not a scan per phone.
 // Query-plan approval must precede extraction. Abort on cap; no silent truncation.
 $outQuery=$db->table('campaign_stage_action_delivery_items as i')->where('i.integration_account_id',$account)->where('i.provider','zapi')->where('i.channel','whatsapp')->whereNotNull('i.provider_message_id')->where('i.provider_message_id','<>','')->whereNull('i.failed_at')->where(function($q)use($localSince,$localCut){$q->whereBetween('i.accepted_at',[$localSince,$localCut])->orWhereBetween('i.sent_at',[$localSince,$localCut])->orWhereBetween('i.delivered_at',[$localSince,$localCut])->orWhereBetween('i.read_at',[$localSince,$localCut]);});
 $scanned=0;$outCap=(int)($cfg['max_outbound_rows']??100000);
 $outQuery->select(['i.id','i.provider_recipient','i.provider_message_id','i.provider_endpoint_key','i.rendered_payload_snapshot','i.accepted_at','i.sent_at','i.delivered_at','i.read_at'])->chunkById(500,function($rows)use($phones,$localSince,$localCut,&$supplemental,&$scanned,$outCap){
  foreach($rows as $i){
   if(++$scanned>$outCap)throw new RuntimeException('outbound row cap exceeded');
   $parsed=\App\Services\Proposals\ValueObjects\BrazilMobilePhone::fromProposalInput((string)$i->provider_recipient);
   if(!$parsed->isReady()||!isset($phones[(string)$parsed->e164()]))continue;$phone=(string)$parsed->e164();
   $at=$i->sent_at??$i->accepted_at; // late delivery/read alone cannot establish send chronology
   if(!$at||\Carbon\Carbon::parse($at,config('app.timezone'))->lt($localSince)||\Carbon\Carbon::parse($at,config('app.timezone'))->gt($localCut))continue;
   $p=json_decode((string)$i->rendered_payload_snapshot,true);if(!is_array($p))continue;$p=$p['payload']??$p;if(!is_array($p))continue;
   $endpoint=(string)$i->provider_endpoint_key;
   if(!in_array($endpoint,['send-text','send-message','send-whatsapp','text'],true))continue;
   $text=$p['message']??$p['text']??$p['body']??null;if(!is_string($text)||trim($text)==='')continue;
   emit(['kind'=>'message','phone'=>$phone,'name'=>'','id'=>'delivery:'.$i->id,'provider_id'=>(string)$i->provider_message_id,'at'=>utc($at),'direction'=>'out','text'=>$text,'button'=>null,'type'=>'text','status'=>'crm_receipt','intent'=>null,'source'=>'campaign_delivery','receipt'=>$i->read_at?'read':($i->delivered_at?'delivered':($i->sent_at?'sent':'accepted'))]);$supplemental++;
  }
 },'i.id','id');

 // Structured evidence. No scheduler, recovery, or sender is invoked.
 $seasonStart=\Carbon\Carbon::create((int)$cfg['season'],1,1,0,0,0,config('app.timezone'));
 $seasonEnd=$seasonStart->copy()->addYear();
 // Hash-indexed tables and mapped legacy contacts are loaded in bounded batches.
 foreach(array_chunk(array_keys($phones),200) as $batch){
  $hashes=[];$parsedPhones=[];$aliasOwners=[];
  foreach($batch as $phone){
   $hashes[$phone]=\App\Services\Proposals\ScheduleProposal::phoneLookupHash($phone);
   $parsedPhones[$phone]=\App\Services\Proposals\ValueObjects\BrazilMobilePhone::fromProposalInput($phone);
   foreach(variants($parsedPhones[$phone]) as $v)$aliasOwners[$v][]=$phone;
  }
  $clickRows=$db->table('natal_proposal_clicks')->where('proposal_flow_id',$flow->id)->whereIn('phone_lookup_hash',array_values($hashes))->where('created_at','>=',$seasonStart)->where('created_at','<',$seasonEnd)->get(['id','phone_lookup_hash','webhook_event_id','request_id','status','reason','proposal_dispatch_id','deadline_at','created_at'])->groupBy('phone_lookup_hash');
  $dispatchRows=$db->table('proposal_dispatches')->where('proposal_flow_id',$flow->id)->whereIn('phone_lookup_hash',array_values($hashes))->where('created_at','>=',$seasonStart)->where('created_at','<',$seasonEnd)->get(['id','phone_lookup_hash','request_id','status','error_code','selected_campaign_id','campaign_scheduled_id','campaign_scheduled_contact_id','scheduled_at'])->groupBy('phone_lookup_hash');
  $intentRows=$db->table('proposal_intents')->where('proposal_flow_id',$flow->id)->whereIn('phone_lookup_hash',array_values($hashes))->where('accepted_at','>=',$seasonStart)->where('accepted_at','<',$seasonEnd)->get(['id','phone_lookup_hash','request_id','state','error_code','proposal_dispatch_id','schedule_id','contact_id','first_stage_id','accepted_at','expires_at'])->groupBy('phone_lookup_hash');
  $allClickIds=$clickRows->flatten(1)->pluck('id')->all();
  $ackRows=collect();
  foreach(array_chunk($allClickIds,500) as $idsChunk){
   $ackRows=$ackRows->concat($db->table('natal_proposal_click_messages')->whereIn('click_id',$idsChunk)->get(['id','click_id','kind','status','provider_message_id','accepted_at','delivered_at','read_at']));
  }
  $ackRows=$ackRows->groupBy('click_id');
  $legacyRows=$db->table('campaign_scheduled_contacts as c')->join('campaign_scheduleds as s','s.id','=','c.campaign_scheduled_id')->whereIn('c.whatsapp',array_map('strval',array_keys($aliasOwners)))->where('s.created_at','>=',$seasonStart)->where('s.created_at','<',$seasonEnd)->where(function($q)use($campaigns,$flow){$q->whereIn('s.campaign_id',$campaigns)->orWhere(function($q)use($flow){$q->where('s.suppression_snapshot->proposal_flow_id',$flow->id)->where('s.suppression_snapshot->proposal_flow_slug',$flow->slug)->where('s.suppression_snapshot->natal_proposal',true);});})->where(function($q){$q->whereNull('s.communication_class')->orWhere('s.communication_class','<>','operational');})->get(['c.id as contact_id','c.whatsapp','s.id as schedule_id','s.campaign_id','s.status','s.created_at'])->groupBy('whatsapp');
  foreach($batch as $phone){
  $hash=$hashes[$phone];$parsed=$parsedPhones[$phone];
  $clicks=$clickRows->get($hash,collect())->map(function($row){$x=clone $row;unset($x->phone_lookup_hash);return $x;})->all();
  $dispatches=$dispatchRows->get($hash,collect())->map(function($row){$x=clone $row;unset($x->phone_lookup_hash);return $x;})->all();
  $intents=$intentRows->get($hash,collect())->map(function($row){$x=clone $row;unset($x->phone_lookup_hash);return $x;})->all();
  $legacy=[];$legacyAliasAmbiguous=false;
  foreach(variants($parsed) as $v){
   foreach($legacyRows->get($v,collect()) as $row){
    // Older variants are potential matches, not a definitive identity.
    $x=clone $row;unset($x->whatsapp);
    if(count($aliasOwners[$v]??[])>1||!in_array($v,[(string)$parsed->e164(),(string)$parsed->nationalDigits(),'55'.$parsed->nationalDigits(),'+55'.$parsed->nationalDigits()],true)){$legacyAliasAmbiguous=true;continue;}
    $legacy[$x->contact_id]=$x;
   }
  }
  $legacy=array_values($legacy);
  $acks=[];foreach($clicks as $c){foreach($ackRows->get($c->id,collect()) as $ack)$acks[]=$ack;}
  $linked=array_map(fn($d)=>(int)$d->campaign_scheduled_contact_id,$dispatches);
  $items=[];
  foreach($dispatches as $d){
   $stage=$cfg['first_stage_by_campaign'][(string)$d->selected_campaign_id]??null;
   if(!$stage||!$d->campaign_scheduled_id||!$d->campaign_scheduled_contact_id)continue;
   foreach($db->table('campaign_stage_action_delivery_items as i')->join('campaign_stage_action_deliveries as d','d.id','=','i.delivery_id')->where('d.campaign_scheduled_id',$d->campaign_scheduled_id)->where('d.campaign_scheduled_contact_id',$d->campaign_scheduled_contact_id)->where('d.campaign_stage_id',$stage)->where('i.channel','whatsapp')->get(['i.id','i.status','i.provider_message_id','i.accepted_at','i.delivered_at','i.read_at','i.sent_at','i.failed_at','i.failure_category','i.outbox_status']) as $item){$item->dispatch_id=$d->id;$item->submitted_at=utc($item->sent_at??$item->accepted_at);$items[]=$item;}
  }
  foreach($legacy as $l){
   if(in_array((int)$l->contact_id,$linked,true))continue;
   $stage=$cfg['first_stage_by_campaign'][(string)$l->campaign_id]??null;if(!$stage)continue;
   foreach($db->table('campaign_stage_action_delivery_items as i')->join('campaign_stage_action_deliveries as d','d.id','=','i.delivery_id')->where('d.campaign_scheduled_id',$l->schedule_id)->where('d.campaign_scheduled_contact_id',$l->contact_id)->where('d.campaign_stage_id',$stage)->where('i.channel','whatsapp')->get(['i.id','i.status','i.provider_message_id','i.accepted_at','i.delivered_at','i.read_at','i.sent_at','i.failed_at','i.failure_category','i.outbox_status']) as $item){$item->legacy_schedule_id=$l->schedule_id;$item->submitted_at=utc($item->sent_at??$item->accepted_at);$items[]=$item;}
  }
  // Two different canonical commercial views: use the more conservative decision.
  $ids=app(\App\Services\Proposals\ResolveProposalCustomer::class)->exactCandidates($parsed)->modelKeys();
  $decisions=app(\App\Services\Natal\NatalCommercialConversionPolicy::class)->decisionsForCustomers($ids,(int)$cfg['season']);
  $purchased=false;$review=count($ids)!==count($decisions);
  foreach($ids as $id){
   $d=$decisions[$id]??null;
   if(isset($validCustomers[$id])||($d['converted']??false))$purchased=true;
   if(!$d||$d['review_reason']!==null)$review=true;
  }
  $identity=count($ids)>1||$legacyAliasAmbiguous?'ambiguous':(count($ids)===1?'unique':'not_found');
  $purchase=$purchased?'yes':($review?'unknown':'no');
  $human=app(\App\Services\Proposals\NatalHumanOptOutGuard::class)->check($phone,false,$ids);
  $general=app(\App\Services\Proposals\ProposalSuppressionChecker::class)->check($parsed,$flow);
  // Do not assert universal clearance for customer-scoped or unverified sources.
  $suppression=($human->isSuppressed()||$general->isSuppressed())?'blocked':'unknown';
  emit(['kind'=>'facts','phone'=>$phone,'clicks'=>$clicks,'click_messages'=>$acks,'dispatches'=>$dispatches,'intents'=>$intents,'legacy'=>$legacy,'items'=>$items,'purchase'=>$purchase,'suppression'=>$suppression,'identity'=>$identity,'legacy_verified'=>false,'legacy_alias_ambiguous'=>$legacyAliasAmbiguous]);
  }
 }
 emit(['kind'=>'end','emitted'=>$emitted,'excluded'=>$excluded,'unreadable'=>$unreadable,'contacts'=>count($phones),'supplemental'=>$supplemental,'outbound_scanned'=>$scanned]);
} finally {$pdo->exec('ROLLBACK');}
