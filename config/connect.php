<?php
	$connect = mysqli_connect('MySQL-5.7', 'root', '', 'medical_system');
	if(!$connect) {
		die("Ошибка: Не удалось подключиться к БД");
	}