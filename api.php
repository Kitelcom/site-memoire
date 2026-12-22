<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require __DIR__ . '/config.php';
function out($data, $code=200){ http_response_code($code); echo json_encode($data, JSON_UNESCAPED_UNICODE); exit; }
function input(){ return $_POST ?: json_decode(file_get_contents('php://input'), true) ?: []; }
function currentUser($pdo){ if(empty($_SESSION['user_id'])) return null; $q=$pdo->prepare('SELECT id,nom,prenom,age,tel,residence,email,created_at FROM users WHERE id=?'); $q->execute([$_SESSION['user_id']]); return $q->fetch() ?: null; }
$action=$_GET['action'] ?? '';
if($action==='list'){
  $users=$pdo->query("SELECT id,nom,prenom,age,tel,residence,email,UNIX_TIMESTAMP(created_at)*1000 AS createdAt FROM users ORDER BY created_at DESC")->fetchAll();
  $posts=$pdo->query("SELECT p.id,p.user_id AS userId,p.titre,p.artiste,p.kind,p.file_path AS url,p.mime,UNIX_TIMESTAMP(p.created_at)*1000 AS createdAt FROM posts p ORDER BY p.created_at DESC")->fetchAll();
  out(['ok'=>true,'users'=>$users,'posts'=>$posts,'me'=>currentUser($pdo)]);
}
if($action==='register'){
  $d=input(); foreach(['nom','prenom','age','tel','residence','email'] as $k) if(empty($d[$k])) out(['ok'=>false,'message'=>'Veuillez remplir tous les champs.'],422);
  if(!filter_var($d['email'],FILTER_VALIDATE_EMAIL)) out(['ok'=>false,'message'=>'Adresse email invalide.'],422);
  $q=$pdo->prepare('SELECT id FROM users WHERE email=?'); $q->execute([trim($d['email'])]); if($q->fetch()) out(['ok'=>false,'message'=>'Cet email possède déjà un compte.'],409);
  $q=$pdo->prepare('INSERT INTO users(nom,prenom,age,tel,residence,email) VALUES(?,?,?,?,?,?)');
  $q->execute([trim($d['nom']),trim($d['prenom']),(int)$d['age'],trim($d['tel']),trim($d['residence']),trim($d['email'])]); $_SESSION['user_id']=(int)$pdo->lastInsertId(); out(['ok'=>true,'me'=>currentUser($pdo)]);
}
if($action==='login'){
  $d=input(); $q=$pdo->prepare('SELECT id FROM users WHERE LOWER(email)=LOWER(?) AND tel=?'); $q->execute([trim($d['email']??''),trim($d['tel']??'')]); $u=$q->fetch(); if(!$u) out(['ok'=>false,'message'=>'Email ou téléphone incorrect.'],401); $_SESSION['user_id']=(int)$u['id']; out(['ok'=>true,'me'=>currentUser($pdo)]);
}
if($action==='logout'){ session_destroy(); out(['ok'=>true]); }
if($action==='publish'){
  $me=currentUser($pdo); if(!$me) out(['ok'=>false,'message'=>'Connectez-vous pour publier.'],401);
  if(empty($_FILES['fichier']) || $_FILES['fichier']['error']!==UPLOAD_ERR_OK) out(['ok'=>false,'message'=>'Fichier non reçu ou trop volumineux.'],422);
  $f=$_FILES['fichier']; if($f['size']>200*1024*1024) out(['ok'=>false,'message'=>'Maximum autorisé : 200 Mo.'],422);
  $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']); $kind=str_starts_with($mime,'video/')?'video':(str_starts_with($mime,'audio/')?'audio':''); if(!$kind) out(['ok'=>false,'message'=>'Seuls les fichiers audio et vidéo sont acceptés.'],422);
  $dir=__DIR__.'/uploads'; if(!is_dir($dir)) mkdir($dir,0755,true); $ext=strtolower(pathinfo($f['name'],PATHINFO_EXTENSION)); $name=bin2hex(random_bytes(16)).($ext?'.'.$ext:''); if(!move_uploaded_file($f['tmp_name'],$dir.'/'.$name)) out(['ok'=>false,'message'=>'Impossible de sauvegarder le fichier.'],500);
  $q=$pdo->prepare('INSERT INTO posts(user_id,titre,artiste,kind,mime,file_path) VALUES(?,?,?,?,?,?)'); $q->execute([$me['id'],trim($_POST['titre']??''),trim($_POST['artiste']??''),$kind,$mime,'uploads/'.$name]); out(['ok'=>true]);
}
if($action==='update'){
  $me=currentUser($pdo); if(!$me) out(['ok'=>false,'message'=>'Connexion requise.'],401); $d=input(); $q=$pdo->prepare('UPDATE posts SET titre=?,artiste=? WHERE id=? AND user_id=?'); $q->execute([trim($d['titre']??''),trim($d['artiste']??''),(int)($d['id']??0),$me['id']]); out(['ok'=>true]);
}
if($action==='delete'){
  $me=currentUser($pdo); if(!$me) out(['ok'=>false,'message'=>'Connexion requise.'],401); $id=(int)($_POST['id']??0); $q=$pdo->prepare('SELECT file_path FROM posts WHERE id=? AND user_id=?'); $q->execute([$id,$me['id']]); $p=$q->fetch(); if($p){ $pdo->prepare('DELETE FROM posts WHERE id=? AND user_id=?')->execute([$id,$me['id']]); $path=__DIR__.'/'.$p['file_path']; if(is_file($path)) unlink($path); } out(['ok'=>true]);
}
out(['ok'=>false,'message'=>'Action inconnue.'],404);
