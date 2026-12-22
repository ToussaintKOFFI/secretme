<?php
declare(strict_types=1);

namespace SecretMe\Controllers;

use SecretMe\Core\Controller;
use SecretMe\Models\HomeModel;
use SecretMe\Services\SurpriseService;

final class HomeController extends Controller
{
    public function page(string $slug): void
    {
        $pages = ['about'=>'home/about','terms'=>'home/terms','privacy'=>'home/privacy','help'=>'home/help'];
        if (!isset($pages[$slug])) { $this->notFound(); return; }
        $this->render($pages[$slug]);
    }

    public function index(): void
    {
        $user = $this->currentUser();
        if (!$user) { $this->render('home/landing'); return; }
        $dashboard = (new HomeModel())->dashboard((int) $user['id']);
        $unread = $dashboard['unread'];
        $recent = $dashboard['recent'];
        $question = $dashboard['question'];
        $availableSurprises = SurpriseService::availableCount((int) $user['id']);
        $upcoming = $dashboard['upcoming'];
        $today = strtotime('today');
        foreach ($upcoming as &$event) {
            if ($event['type']==='anniversaire' && $event['jour_anniversaire'] && $event['mois_anniversaire']) {
                $year=(int)date('Y');$eventTime=mktime(12,0,0,(int)$event['mois_anniversaire'],(int)$event['jour_anniversaire'],$year);
                if($eventTime<$today)$eventTime=mktime(12,0,0,(int)$event['mois_anniversaire'],(int)$event['jour_anniversaire'],$year+1);
                $event['date_affichee']=french_short_date($eventTime);$event['tri_date']=$eventTime;
            } elseif ($event['date_evenement']) {
                $eventTime=(int)strtotime((string)$event['date_evenement']);$event['date_affichee']=french_short_date($eventTime);$event['tri_date']=$eventTime;
            } else { $event['tri_date']=PHP_INT_MAX;$event['date_affichee']='Date à définir'; }
        }
        unset($event);
        usort($upcoming,static fn(array $a,array $b):int=>$a['tri_date']<=>$b['tri_date']);
        $nextEvent=null;foreach($upcoming as $event){if($event['tri_date']>=$today){$nextEvent=$event;break;}}
        $this->render('home/dashboard', compact('user', 'unread', 'recent', 'question','availableSurprises','nextEvent'));
    }
}
