<?php
// Executed via stdin on the authorized host. No remote file installation.
declare(strict_types=1);
$cfg=json_decode(base64_decode($argv[1]??'',true)?:'',true,512,JSON_THROW_ON_ERROR);
if (!$cfg['release_verified'] || !$cfg['bootstrap_readonly_verified']) exit(2);
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=Illuminate\Support\Facades\DB::connection();
$db->useWriteConnectionWhenReading(true); // same PDO for all SELECTs; actual user must be read-only
$pdo=$db->getPdo();
$pdo->exec("SET SESSION TRANSACTION READ ONLY");
$pdo->exec("START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY");
function emit(array $x):void {echo json_encode($x,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR)."\n";}
function utc($v):?string {return $v?\Carbon\Carbon::parse($v)->utc()->toIso8601String():null;}
try {
 $cut=\Carbon\Carbon::now('UTC');
 $since=\Carbon\Carbon::parse($cfg['since'])->utc();
 $flow=\App\Models\ProposalFlow::query()->where('slug',$cfg['flow_slug'])->sole();
 $campaigns=array_map('intval',array_keys($cfg['first_stage_by_campaign']));
 if (!in_array((int)$flow->with_name_campaign_id,$campaigns,true)||!in_array((int)$flow->without_name_campaign_id,$campaigns,true)) throw new RuntimeException('campaign mapping missing');
 $account=(int)$cfg['account_id'];
 $integration=\App\Models\IntegrationAccount::query()->with('legacyMessageInstance')->where('provider','zapi')->where('channel','whatsapp')->findOrFail($account);
 $instance=(string)$integration->legacyMessageInstance?->zapi_instance;
 if($instance==='') throw new RuntimeException('instance mapping unavailable');
 $validCustomers=array_fill_keys(app(\App\Services\Reports\NatalValidOrdersQuery::class)->getValidCustomerIds(\Carbon\CarbonImmutable::instance($cut), (int)$cfg['season'], 'natal'),true);
 $q=\App\Models\ProviderWebhookEvent::query()->where('provider','zapi')->where('channel','whatsapp')->where('event_type','ReceivedCallback')->where('integration_account_id',$account)->where('received_at','>=',$since)->where('received_at','<=',$cut);
 $n=(clone $q)->count(); if ($n>(int)$cfg['max_events']) throw new RuntimeException('event cap exceeded');
 emit(['kind'=>'meta','as_of'=>$cut->toIso8601String(),'since'=>$since->toIso8601String(),'events'=>$n,'outbound_complete'=>(bool)$cfg['outbound_complete'],'proposal_history_complete'=>(bool)$cfg['proposal_history_complete'],'ad_phrases'=>$cfg['ad_phrases']??[],'account_id'=>$account]);
 $phones=[];$excluded=0;$unreadable=0;$emitted=0;$supplemental=0;
 $q->select(['id','integration_account_id','provider_message_id','occurred_at','received_at','processing_status','payload_redacted','payload_encrypted'])->chunkById(250,function($rows) use (&$phones,&$excluded,&$unreadable,&$emitted,$instance){
  foreach($rows as $e){
   try {$p=$e->payload_encrypted;} catch(Throwable $t){$unreadable++;continue;}
   if(!is_array($p)){$unreadable++;continue;}
   if(($p['instanceId']??null)!==$instance){$excluded++;continue;}
   foreach(['isGroup','isNewsletter','waitingMessage','isStatusReply'] as $flag) if(filter_var($p[$flag]??false,FILTER_VALIDATE_BOOLEAN)){$excluded++;continue 2;}
   $raw=(string)($p['phone']??''); if(!preg_match('/^[+0-9 ()-]+$/D',$raw)){$excluded++;continue;}
   $phone=\App\Services\Proposals\ValueObjects\BrazilMobilePhone::fromProposalInput($raw);
   if(!$phone->isReady()){$excluded++;continue;}
   $number=(string)$phone->e164();$phones[$number]=true;
   $button=null;
   foreach(['buttonReply.buttonId','buttonsResponseMessage.buttonId'] as $path){$v=data_get($p,$path);if(is_string($v)&&trim($v)!==''){$button=$v;break;}}
   $text=data_get($p,'text.message');if(!is_string($text))$text='';
   $reference=$p['referenceMessageId']??null;
   emit(['kind'=>'message','phone'=>$number,'name'=>(string)($p['senderName']??''),'id'=>(string)$e->id,'provider_id'=>(string)$e->provider_message_id,'at'=>utc($e->occurred_at??$e->received_at),'direction'=>filter_var($p['fromMe']??false,FILTER_VALIDATE_BOOLEAN)?'out':'in','text'=>$text,'reference'=>is_string($reference)?$reference:null,'button'=>is_string($button)?$button:null,'type'=>data_get($e->payload_redacted,'message_type','unknown'),'status'=>$e->processing_status,'intent'=>data_get($e->payload_redacted,'chatbot_intent')]);$emitted++;
  }
 });
 // Structured evidence. No scheduler, recovery, or sender is invoked.
 foreach(array_keys($phones) as $phone){
  $hash=\App\Services\Proposals\ScheduleProposal::phoneLookupHash($phone);
  $clicks=$db->table('natal_proposal_clicks')->where('proposal_flow_id',$flow->id)->where('phone_lookup_hash',$hash)->get(['id','webhook_event_id','request_id','status','reason','proposal_dispatch_id','deadline_at','created_at'])->all();
  $dispatches=$db->table('proposal_dispatches')->where('proposal_flow_id',$flow->id)->where('phone_lookup_hash',$hash)->get(['id','request_id','status','error_code','selected_campaign_id','campaign_scheduled_id','campaign_scheduled_contact_id','scheduled_at'])->all();
  $intents=$db->table('proposal_intents')->where('proposal_flow_id',$flow->id)->where('phone_lookup_hash',$hash)->get(['id','request_id','state','error_code','proposal_dispatch_id','schedule_id','contact_id','first_stage_id','accepted_at','expires_at'])->all();
  $parsed=\App\Services\Proposals\ValueObjects\BrazilMobilePhone::fromProposalInput($phone);
  // Additional CRM outbound evidence from the same account and recipient, never provider HTTP.
  // Only persisted positive receipt with provider ID; restrict to the conversation window.
  $outVariants=array_values(array_unique([$phone,$parsed->nationalDigits(),'55'.$parsed->nationalDigits()]));
  $outQuery=$db->table('campaign_stage_action_delivery_items as i')->where('i.integration_account_id',$account)->where('i.provider','zapi')->where('i.channel','whatsapp')->whereIn('i.provider_recipient',$outVariants)->whereNotNull('i.provider_message_id')->where('i.provider_message_id','<>','')->whereNull('i.failed_at')->where(function($q)use($since,$cut){$q->whereBetween('i.accepted_at',[$since,$cut])->orWhereBetween('i.sent_at',[$since,$cut])->orWhereBetween('i.delivered_at',[$since,$cut])->orWhereBetween('i.read_at',[$since,$cut]);});
  $outQuery->select(['i.id','i.provider_message_id','i.provider_endpoint_key','i.rendered_payload_snapshot','i.accepted_at','i.sent_at','i.delivered_at','i.read_at'])->chunkById(200,function($rows)use($phone,$since,$cut,&$supplemental){
   foreach($rows as $i){
    $at=$i->sent_at??$i->accepted_at??$i->delivered_at??$i->read_at;
    if(!$at||\Carbon\Carbon::parse($at)->lt($since)||\Carbon\Carbon::parse($at)->gt($cut))continue;
    $p=json_decode((string)$i->rendered_payload_snapshot,true);if(!is_array($p))continue;
    $p=$p['payload']??$p;if(!is_array($p))continue;
    $endpoint=(string)$i->provider_endpoint_key;
    if(!in_array($endpoint,['send-text','send-message','send-whatsapp','text'],true))continue;
    $text=$p['message']??$p['text']??$p['body']??null;if(!is_string($text)||trim($text)==='')continue;
    emit(['kind'=>'message','phone'=>$phone,'name'=>'','id'=>'delivery:'.$i->id,'provider_id'=>(string)$i->provider_message_id,'at'=>utc($at),'direction'=>'out','text'=>$text,'button'=>null,'type'=>'text','status'=>'crm_receipt','intent'=>null,'source'=>'campaign_delivery','receipt'=>$i->read_at?'read':($i->delivered_at?'delivered':($i->sent_at?'sent':'accepted'))]);$supplemental++;
   }
  },'i.id','id');
  $variants=array_values(array_unique([$phone,$parsed->nationalDigits(),'55'.$parsed->nationalDigits()]));
  $legacy=$db->table('campaign_scheduled_contacts as c')->join('campaign_scheduleds as s','s.id','=','c.campaign_scheduled_id')->whereIn('c.whatsapp',$variants)->whereIn('s.campaign_id',$campaigns)->where('s.communication_class','!=','operational')->get(['c.id as contact_id','s.id as schedule_id','s.campaign_id','s.status'])->all();
  $linked=array_map(fn($d)=>(int)$d->campaign_scheduled_contact_id,$dispatches);
  $items=[];
  foreach($dispatches as $d){
   $stage=$cfg['first_stage_by_campaign'][(string)$d->selected_campaign_id]??null;
   if(!$stage||!$d->campaign_scheduled_id||!$d->campaign_scheduled_contact_id)continue;
   foreach($db->table('campaign_stage_action_delivery_items as i')->join('campaign_stage_action_deliveries as d','d.id','=','i.delivery_id')->where('d.campaign_scheduled_id',$d->campaign_scheduled_id)->where('d.campaign_scheduled_contact_id',$d->campaign_scheduled_contact_id)->where('d.campaign_stage_id',$stage)->where('i.channel','whatsapp')->get(['i.id','i.status','i.provider_message_id','i.accepted_at','i.delivered_at','i.read_at','i.sent_at','i.failed_at','i.failure_category','i.outbox_status']) as $item){$item->dispatch_id=$d->id;$items[]=$item;}
  }
  foreach($legacy as $l){
   if(in_array((int)$l->contact_id,$linked,true))continue;
   $stage=$cfg['first_stage_by_campaign'][(string)$l->campaign_id]??null;if(!$stage)continue;
   foreach($db->table('campaign_stage_action_delivery_items as i')->join('campaign_stage_action_deliveries as d','d.id','=','i.delivery_id')->where('d.campaign_scheduled_id',$l->schedule_id)->where('d.campaign_scheduled_contact_id',$l->contact_id)->where('d.campaign_stage_id',$stage)->where('i.channel','whatsapp')->get(['i.id','i.status','i.provider_message_id','i.accepted_at','i.delivered_at','i.read_at','i.sent_at','i.failed_at','i.failure_category','i.outbox_status']) as $item){$item->legacy_schedule_id=$l->schedule_id;$items[]=$item;}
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
  $identity=count($ids)>1?'ambiguous':(count($ids)===1?'unique':'not_found');
  $purchase=$purchased?'yes':($review?'unknown':'no');
  $human=app(\App\Services\Proposals\NatalHumanOptOutGuard::class)->check($phone,false,$ids);
  $general=app(\App\Services\Proposals\ProposalSuppressionChecker::class)->check($parsed,$flow);
  // Do not assert universal clearance for customer-scoped or unverified sources.
  $suppression=($human->isSuppressed()||$general->isSuppressed())?'blocked':'unknown';
  emit(['kind'=>'facts','phone'=>$phone,'clicks'=>$clicks,'dispatches'=>$dispatches,'intents'=>$intents,'legacy'=>$legacy,'items'=>$items,'purchase'=>$purchase,'suppression'=>$suppression,'identity'=>$identity,'legacy_verified'=>false]);
 }
 emit(['kind'=>'end','emitted'=>$emitted,'excluded'=>$excluded,'unreadable'=>$unreadable,'contacts'=>count($phones),'supplemental'=>$supplemental]);
} finally {$pdo->exec('ROLLBACK');}
