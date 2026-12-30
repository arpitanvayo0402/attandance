<?php
require_once __DIR__.'/../includes/bootstrap.php';require_role('employee');$pageTitle='My Dashboard';
$me=user();$id=(int)$me['id'];$todayDate=date('Y-m-d');

/* ---------- Today ---------- */
$q=$pdo->prepare("SELECT * FROM attendance WHERE user_id=? AND attendance_date=?");$q->execute([$id,$todayDate]);$today=$q->fetch()?:null;
$offToday=att_non_working_reason($pdo,$todayDate);
if($today)        { $todayState=$today['check_out']?'done':'working'; }
elseif($offToday) { $todayState='off'; }
else              { $todayState='pending'; }
$cutLabel=date('g:i A',strtotime(att_cutoff($pdo)));

/* ---------- This month (same rules as the Attendance pages) ---------- */
$regNow=att_month_register($pdo,(int)date('Y'),(int)date('n'),$id);
$ms=$regNow['employees'][0]['summary']??['working'=>0,'present'=>0,'half_day'=>0,'absent'=>0,'on_leave'=>0,'weekly_off'=>0,'holiday'=>0,'attendance_days'=>0,'percent'=>0];

/* ---------- This week, Monday → Sunday (may span two months) ---------- */
$weekStart=date('Y-m-d',strtotime('monday this week'));
$weekDays=[];$cells=[];
foreach([$weekStart,date('Y-m-d',strtotime($weekStart.' +6 days'))] as $d){
 $ym=substr($d,0,7); if(isset($cells[$ym])) continue;
 $r=att_month_register($pdo,(int)substr($d,0,4),(int)substr($d,5,2),$id);
 $cells[$ym]=$r['employees'][0]['cells']??[];
}
for($i=0;$i<7;$i++){
 $d=date('Y-m-d',strtotime($weekStart." +$i days"));
 $weekDays[$d]=$cells[substr($d,0,7)][$d]??['code'=>'future','in'=>null,'out'=>null];
}

/* ---------- Tasks ---------- */
$q=$pdo->prepare("SELECT t.id,t.title,t.priority,t.status,t.due_date,c.name creator FROM tasks t JOIN users c ON c.id=t.created_by
  WHERE t.assigned_to=? AND t.status<>'completed'
  ORDER BY (t.due_date IS NULL), t.due_date, FIELD(t.priority,'high','medium','low'), t.created_at DESC LIMIT 5");
$q->execute([$id]);$tasks=$q->fetchAll();
$q=$pdo->prepare("SELECT COUNT(*) total, SUM(due_date IS NOT NULL AND due_date<?) overdue, SUM(status='in_progress') progress FROM tasks WHERE assigned_to=? AND status<>'completed'");
$q->execute([$todayDate,$id]);$tc=$q->fetch();$openTasks=(int)$tc['total'];$overdue=(int)$tc['overdue'];$inProgress=(int)$tc['progress'];
$q=$pdo->prepare("SELECT COUNT(*) FROM tasks WHERE assigned_to=? AND status='completed'");$q->execute([$id]);$doneTasks=(int)$q->fetchColumn();

/* ---------- Leave ---------- */
$q=$pdo->prepare("SELECT start_date,end_date,reason,status,admin_response FROM leave_requests WHERE user_id=? ORDER BY created_at DESC LIMIT 3");$q->execute([$id]);$recentLeaves=$q->fetchAll();
$q=$pdo->prepare("SELECT COUNT(*) FROM leave_requests WHERE user_id=? AND status='pending'");$q->execute([$id]);$pendingLeaves=(int)$q->fetchColumn();

/* ---------- Upcoming: holidays, approved leave, next weekly off ---------- */
$upcoming=[];
$h=att_holidays($pdo,$todayDate,date('Y-m-d',strtotime('+60 days')));
foreach(array_slice($h,0,3,true) as $d=>$name) $upcoming[]=['date'=>$d,'title'=>$name,'sub'=>'Company holiday','icon'=>'stars','cls'=>'ic-purple'];
$q=$pdo->prepare("SELECT start_date,end_date FROM leave_requests WHERE user_id=? AND status='approved' AND end_date>=? ORDER BY start_date LIMIT 2");$q->execute([$id,$todayDate]);
foreach($q as $l){ $n=(int)((strtotime($l['end_date'])-strtotime($l['start_date']))/86400)+1;
 $upcoming[]=['date'=>max($l['start_date'],$todayDate),'title'=>'Approved leave','sub'=>fmt_date($l['start_date']).($n>1?' → '.fmt_date($l['end_date']):'').' · '.$n.' day'.($n>1?'s':''),'icon'=>'airplane-fill','cls'=>'ic-sky']; }
$nextSun=date('Y-m-d',strtotime(date('w')==='0'?'today':'next sunday'));
$upcoming[]=['date'=>$nextSun,'title'=>'Weekly off','sub'=>'Sunday — no check-in needed','icon'=>'cup-hot-fill','cls'=>'ic-amber'];
usort($upcoming,fn($a,$b)=>strcmp($a['date'],$b['date']));$upcoming=array_slice($upcoming,0,4);

$first=strtok($me['name'],' ');
$quotes=['Small steps every day add up to big results.','Focus on progress, not perfection.','Great things are done by a series of small things.','Make today count.','Your best work is still ahead of you.'];
$quote=$quotes[(int)date('z')%count($quotes)];
function rel_day(string $d): string { $t=date('Y-m-d'); if($d===$t) return 'Today'; if($d===date('Y-m-d',strtotime('+1 day'))) return 'Tomorrow'; return date('D, d M',strtotime($d)); }
require __DIR__.'/../includes/header.php';?>

<!-- ================= HERO ================= -->
<div class="ed-page">
<section class="ed-hero">
  <span class="ed-orb o1"></span><span class="ed-orb o2"></span><span class="ed-grid"></span>
  <div class="ed-hero-main">
    <div class="ed-hello">
      <div class="ed-avatar"><?=avatar($me['name'],'lg',$me['avatar_path']??null)?><span class="ed-online"></span></div>
      <div>
        <span class="ed-date"><i class="bi bi-calendar3"></i> <?=date('l, d F Y')?></span>
        <h1><?=e(greeting())?>, <span><?=e($first)?></span> <span class="ed-wave">👋</span></h1>
        <p><i class="bi bi-quote"></i> <?=e($quote)?></p>
      </div>
    </div>

    <div class="ed-today state-<?=$todayState?>">
      <div class="ed-today-top">
        <span class="ed-today-label">Today</span>
        <span class="ed-clock" data-live-clock><?=date('h:i:s A')?></span>
      </div>
      <div class="ed-status">
        <?php if($todayState==='working'):?><span class="ed-dot pulse"></span> On shift · <?=e(att_label(att_record_code($today)))?>
        <?php elseif($todayState==='done'):?><span class="ed-dot"></span> Shift completed · <?=e(att_label(att_record_code($today)))?>
        <?php elseif($todayState==='off'):?><span class="ed-dot off"></span> <?=e($offToday[1])?>
        <?php else:?><span class="ed-dot wait"></span> Not checked in yet<?php endif;?>
      </div>
      <div class="ed-today-grid">
        <div><small>Check in</small><strong><?=e(fmt_time($today['check_in']??null))?></strong></div>
        <div><small>Check out</small><strong><?=e(fmt_time($today['check_out']??null))?></strong></div>
        <div><small>Worked</small><strong <?= $todayState==='working'?'data-worked-since="'.(strtotime($today['check_in'])*1000).'"':'' ?>><?php
          if($today){$m=max(0,(int)round(((($today['check_out']?strtotime($today['check_out']):time()))-strtotime($today['check_in']))/60));echo intdiv($m,60).'h '.str_pad((string)($m%60),2,'0',STR_PAD_LEFT).'m';} else echo '—'; ?></strong></div>
      </div>
      <?php if($todayState==='pending'):?>
        <form method="post" action="/anvayo/attendance.php">
          <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="in"><input type="hidden" name="then" value="dashboard">
          <button class="ed-cta"><i class="bi bi-fingerprint"></i> Check in now</button>
        </form>
        <div class="ed-cta-hint">Check in before <?=e($cutLabel)?> for a full day</div>
      <?php elseif($todayState==='working'):?>
        <a class="ed-cta out" href="/anvayo/attendance.php?checkout=1"><i class="bi bi-box-arrow-left"></i> Check out</a>
      <?php elseif($todayState==='done'):?>
        <span class="ed-cta done"><i class="bi bi-check2-circle"></i> All done for today</span>
      <?php else:?>
        <span class="ed-cta done"><i class="bi bi-cup-hot"></i> Enjoy your day off</span>
      <?php endif;?>
    </div>
  </div>
</section>

<!-- ================= STAT CARDS ================= -->
<div class="row g-2 g-lg-3 mb-3">
  <div class="col-sm-6 col-xl-3">
    <a class="ed-stat" href="/anvayo/attendance.php">
      <div class="ed-ring" style="--p:<?=$ms['percent']?>"><span><?=$ms['percent']?>%</span></div>
      <div><div class="ed-stat-label">Attendance · <?=date('M')?></div><div class="ed-stat-value"><?=att_num($ms['attendance_days'])?><small> / <?=$ms['working']?> days</small></div><div class="ed-stat-sub">Present + ½ half days</div></div>
    </a>
  </div>
  <div class="col-sm-6 col-xl-3">
    <a class="ed-stat" href="/anvayo/attendance.php">
      <span class="ed-stat-ic ic-green"><i class="bi bi-person-check-fill"></i></span>
      <div><div class="ed-stat-label">Present days</div><div class="ed-stat-value"><?=$ms['present']?></div>
      <div class="ed-stat-sub"><span class="txt-warn"><?=$ms['half_day']?> half</span> · <span class="txt-danger"><?=$ms['absent']?> absent</span></div></div>
    </a>
  </div>
  <div class="col-sm-6 col-xl-3">
    <a class="ed-stat" href="/anvayo/tasks.php">
      <span class="ed-stat-ic ic-indigo"><i class="bi bi-kanban-fill"></i></span>
      <div><div class="ed-stat-label">Open tasks</div><div class="ed-stat-value"><?=$openTasks?></div>
      <div class="ed-stat-sub"><?php if($overdue):?><span class="txt-danger"><i class="bi bi-exclamation-circle-fill"></i> <?=$overdue?> overdue</span><?php else:?><?=$inProgress?> in progress · <?=$doneTasks?> done<?php endif;?></div></div>
    </a>
  </div>
  <div class="col-sm-6 col-xl-3">
    <a class="ed-stat" href="/anvayo/leaves.php">
      <span class="ed-stat-ic ic-pink"><i class="bi bi-airplane-fill"></i></span>
      <div><div class="ed-stat-label">Leave this month</div><div class="ed-stat-value"><?=$ms['on_leave']?><small> day<?=$ms['on_leave']==1?'':'s'?></small></div>
      <div class="ed-stat-sub"><?=$pendingLeaves?> request<?=$pendingLeaves===1?'':'s'?> pending</div></div>
    </a>
  </div>
</div>

<div class="row g-3">
  <!-- ================= THIS WEEK ================= -->
  <div class="col-xl-8">
    <div class="panel h-100">
      <div class="panel-head">
        <div><h2 class="panel-title"><i class="bi bi-calendar-week"></i> This week</h2><div class="panel-sub"><?=e(date('d M',strtotime($weekStart)))?> – <?=e(date('d M Y',strtotime($weekStart.' +6 days')))?></div></div>
        <a href="/anvayo/attendance.php" class="btn btn-sm btn-outline-primary">Full calendar <i class="bi bi-arrow-right"></i></a>
      </div>
      <div class="ed-week">
        <?php foreach($weekDays as $d=>$c): $isToday=$d===$todayDate; ?>
          <div class="ed-day s-<?=e($c['code'])?><?= $isToday?' today':'' ?>">
            <span class="ed-day-name"><?=date('D',strtotime($d))?></span>
            <span class="ed-day-num"><?=date('j',strtotime($d))?></span>
            <span class="ed-day-tag"><?= in_array($c['code'],['future','not_joined'],true)?'—':e(ATT_CODES[$c['code']][1]??'') ?></span>
            <span class="ed-day-time"><?php if($c['in']):?><?=e(date('h:i',strtotime($c['in'])))?><?= $c['out']?' – '.e(date('h:i',strtotime($c['out']))):'' ?><?php else:?>&nbsp;<?php endif;?></span>
          </div>
        <?php endforeach;?>
      </div>

      <?php $tot=max(1,$ms['present']+$ms['half_day']+$ms['absent']+$ms['on_leave']); ?>
      <div class="ed-month">
        <div class="d-flex justify-content-between align-items-center mb-2"><strong>This month so far</strong><span class="muted small"><?=$ms['working']?> working days · <?=$ms['weekly_off']?> weekly offs<?= $ms['holiday']?' · '.$ms['holiday'].' holidays':'' ?></span></div>
        <div class="ed-stack">
          <?php foreach([['present','Present','#10b981'],['half_day','Half day','#f59e0b'],['on_leave','Leave','#0ea5e9'],['absent','Absent','#ef4444']] as [$k,$lbl,$col]): if(!$ms[$k]) continue; ?>
            <span style="width:<?=round($ms[$k]/$tot*100,2)?>%;background:<?=$col?>" title="<?=e($lbl)?>: <?=$ms[$k]?>"></span>
          <?php endforeach;?>
          <?php if(!($ms['present']+$ms['half_day']+$ms['absent']+$ms['on_leave'])):?><span style="width:100%;background:var(--track)"></span><?php endif;?>
        </div>
        <div class="ed-legend">
          <span><i style="background:#10b981"></i>Present <b><?=$ms['present']?></b></span>
          <span><i style="background:#f59e0b"></i>Half day <b><?=$ms['half_day']?></b></span>
          <span><i style="background:#0ea5e9"></i>Leave <b><?=$ms['on_leave']?></b></span>
          <span><i style="background:#ef4444"></i>Absent <b><?=$ms['absent']?></b></span>
        </div>
      </div>
    </div>
  </div>

  <!-- ================= MY TASKS ================= -->
  <div class="col-xl-4">
    <div class="panel h-100 d-flex flex-column">
      <div class="panel-head"><h2 class="panel-title"><i class="bi bi-list-check"></i> My tasks</h2><a href="/anvayo/tasks.php" class="small fw-semibold text-decoration-none">View all</a></div>
      <?php if($tasks):?>
        <ul class="ed-tasks">
          <?php foreach($tasks as $t): $od=$t['due_date'] && $t['due_date']<$todayDate; ?>
            <li class="prio-<?=e($t['priority'])?>">
              <a href="/anvayo/tasks.php">
                <span class="ed-task-dot"></span>
                <span class="ed-task-main"><strong><?=e($t['title'])?></strong>
                  <small><?php if($t['due_date']):?><span class="<?= $od?'txt-danger':'' ?>"><i class="bi bi-<?= $od?'exclamation-circle':'calendar3' ?>"></i> <?= $od?'Overdue · ':'' ?><?=e(rel_day($t['due_date']))?></span><?php else:?>No due date<?php endif;?> · by <?=e(strtok($t['creator'],' '))?></small>
                </span>
                <?=status_badge($t['status'])?>
              </a>
            </li>
          <?php endforeach;?>
        </ul>
      <?php else:?>
        <div class="ed-empty"><span><i class="bi bi-clipboard-check"></i></span><strong>You're all caught up!</strong><small>No open tasks right now.</small><a href="/anvayo/tasks.php" class="btn btn-sm btn-outline-primary mt-2"><i class="bi bi-plus-lg"></i> Add a task</a></div>
      <?php endif;?>
    </div>
  </div>

  <!-- ================= UPCOMING ================= -->
  <div class="col-md-6 col-xl-4">
    <div class="panel h-100">
      <div class="panel-head"><h2 class="panel-title"><i class="bi bi-calendar-event"></i> Upcoming</h2></div>
      <ul class="ed-upcoming">
        <?php foreach($upcoming as $u):?>
          <li><span class="ed-up-date"><b><?=date('d',strtotime($u['date']))?></b><?=date('M',strtotime($u['date']))?></span>
            <div><strong><?=e($u['title'])?></strong><small><?=e(rel_day($u['date']))?> · <?=e($u['sub'])?></small></div>
            <span class="stat-icon <?=$u['cls']?>"><i class="bi bi-<?=$u['icon']?>"></i></span></li>
        <?php endforeach;?>
      </ul>
    </div>
  </div>

  <!-- ================= LEAVE REQUESTS ================= -->
  <div class="col-md-6 col-xl-4">
    <div class="panel h-100 d-flex flex-column">
      <div class="panel-head"><h2 class="panel-title"><i class="bi bi-airplane"></i> Leave requests</h2><a href="/anvayo/leaves.php" class="small fw-semibold text-decoration-none">View all</a></div>
      <?php if($recentLeaves):?>
        <ul class="ed-leaves">
          <?php foreach($recentLeaves as $l): $n=(int)((strtotime($l['end_date'])-strtotime($l['start_date']))/86400)+1; ?>
            <li><div><strong><?=e(date('d M',strtotime($l['start_date'])))?><?= $n>1?' – '.e(date('d M',strtotime($l['end_date']))):'' ?> <span class="muted fw-normal">· <?=$n?> day<?=$n>1?'s':''?></span></strong><small><?=e($l['reason'])?></small></div><?=status_badge($l['status'])?></li>
          <?php endforeach;?>
        </ul>
      <?php else:?>
        <div class="ed-empty"><span><i class="bi bi-sun"></i></span><strong>No leave requests yet</strong><small>Plan some well-earned time off.</small></div>
      <?php endif;?>
      <a href="/anvayo/leaves.php" class="btn btn-light w-100 mt-auto"><i class="bi bi-plus-lg"></i> Apply for leave</a>
    </div>
  </div>

  <!-- ================= QUICK ACTIONS ================= -->
  <div class="col-md-12 col-xl-4">
    <div class="panel h-100">
      <div class="panel-head"><h2 class="panel-title"><i class="bi bi-lightning-charge-fill"></i> Quick actions</h2></div>
      <div class="ed-actions">
        <a href="/anvayo/attendance.php" class="g1"><i class="bi bi-fingerprint"></i><span>Attendance</span></a>
        <a href="/anvayo/leaves.php" class="g2"><i class="bi bi-airplane"></i><span>Apply leave</span></a>
        <a href="/anvayo/tasks.php" class="g3"><i class="bi bi-kanban"></i><span>My tasks</span></a>
        <a href="/anvayo/profile.php" class="g4"><i class="bi bi-person-circle"></i><span>My profile</span></a>
      </div>
    </div>
  </div>
</div>
</div><!-- /.ed-page -->
<?php require __DIR__.'/../includes/footer.php';?>
