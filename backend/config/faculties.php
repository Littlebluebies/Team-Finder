<?php

// Faculties of RMUTT (มทร.ธัญบุรี). The registration and profile forms accept only these names.
// Thai Traditional Medicine College is now คณะการแพทย์บูรณาการ (im.rmutt.ac.th).
return [
    'คณะครุศาสตร์อุตสาหกรรม',
    'คณะเทคโนโลยีการเกษตร',
    'คณะเทคโนโลยีคหกรรมศาสตร์',
    'คณะเทคโนโลยีสื่อสารมวลชน',
    'คณะบริหารธุรกิจ',
    'คณะวิทยาศาสตร์และเทคโนโลยี',
    'คณะวิศวกรรมศาสตร์',
    'คณะศิลปกรรมศาสตร์',
    'คณะศิลปศาสตร์',
    'คณะสถาปัตยกรรมศาสตร์',
    'คณะพยาบาลศาสตร์',
    'คณะการแพทย์บูรณาการ',
    // Not a faculty: lets people outside RMUTT join (no study year).
    app\models\User::OUTSIDER,
];
