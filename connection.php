<?php
define('server','localhost');
define('username','root');
define('password','purple');
define('db','radyxbh');

$conn = mysqli_connect(server,username,password,db);

if(!$conn){
    die('Error: Failed Connection').mysqli_connect_error();
}