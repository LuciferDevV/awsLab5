## Лабораторная работа №5

### Облачные базы данных: Amazon RDS и DynamoDB

---

## Цель работы

Данная лабораторная работа направлена на освоение облачных сервисов AWS, связанных с хранением данных. В рамках задания необходимо:

* Настроить инфраструктуру в AWS (VPC, подсети, Security Groups).
* Создать реляционную базу данных MySQL с помощью Amazon RDS.
* Подключиться к базе данных с виртуальной машины EC2 и выполнить CRUD-операции.
* Создать и протестировать **Read Replica**.
* (Дополнительно) Ознакомиться с Amazon DynamoDB.
* Для DevOps-студентов: возможно применение Terraform для автоматизации (опционально).

---

# Шаг 1. Подготовка сети (VPC / Subnets / Security Groups)

### 1. Создание VPC

В консоли AWS:
**VPC → Create VPC → VPC and more**

Параметры:

* **Название:** `project-vpc`
* Количество подсетей:

  * 2 публичные (для EC2)
  * 2 приватные (для базы данных)
* Подсети должны быть распределены по разным Availability Zones (например: `eu-central-1a`, `eu-central-1b`).


### 2. Security Group для веб-приложения (`web-security-group`)

![1](screenshots/scr1.jpg)


**Inbound Rules:**

| Протокол | Порт | Источник                             |
| -------- | ---- | ------------------------------------ |
| HTTP     | 80   | 0.0.0.0/0                            |
| SSH      | 22   | ваш IP или 0.0.0.0/0 (учебный режим) |

**Outbound Rules:**

| Протокол | Порт | Назначение              |
| -------- | ---- | ----------------------- |
| MySQL    | 3306 | db-mysql-security-group |

---

### 3. Security Group для базы данных (`db-mysql-security-group`)

![2](screenshots/scr2.jpg)

**Inbound Rules:**

| Протокол | Порт | Источник           |
| -------- | ---- | ------------------ |
| MySQL    | 3306 | web-security-group |

Таким образом, подключаться к базе может только EC2-инстанс из веб-группы.

---

# Шаг 2. Развёртывание Amazon RDS (MySQL)

## 1. Создание Subnet Group

RDS → Subnet groups → Create DB Subnet Group

* **Название:** `project-rds-subnet-group`
* **VPC:** `project-vpc`
* **Подсети:** 2 приватные подсети из разных AZ

![3](screenshots/scr3.jpg)

### Для чего нужна Subnet Group?

DB Subnet Group — это набор подсетей внутри VPC, из которых RDS выбирает место для создания сетевых интерфейсов.
Subnet Group нужна, чтобы указать, в каких подсетях VPC Amazon RDS может создавать базу данных. Без неё RDS просто не знает, куда именно в вашей сети размещать инстанс.

---

## 2. Создание базы данных RDS

![4](screenshots/scr4.jpg)

**RDS → Databases → Create database → Standard Create**

![5](screenshots/scr5.jpg)

### Основные параметры:

* **Engine:** MySQL
* **Version:** 8.0.42
* **Template:** Free Tier
* **Deployment:** Single-AZ
* **DB instance identifier:** `project-rds-mysql-prod`
* **Master username:** `admin`
* **Пароль:** (создать и сохранить)
* **Instance Class:** `db.t3.micro`

### Storage:

* Тип: gp3
* Объём: 20 GB
* Autoscaling: включён (до 100 GB)

### Connectivity:

* VPC: `project-vpc`
* DB subnet group: `project-rds-subnet-group`
* Public access: NO
* Security group: `db-mysql-security-group`

### Additional configuration:

* Initial database name: `project_db`
* Automatic backups: включено
* Encryption: выключено
* Auto minor version upgrade: выключено

После создания дождаться статуса **Available** и сохранить **endpoint** базы данных.

![6](screenshots/scr6.jpg)
![7](screenshots/scr7.jpg)

---

# Шаг 3. EC2 для подключения к базе

Создание EC2 в публичной подсети

* EC2 → Launch Instance → Select Amazon Linux 2023 / Amazon Linux 2
* Subnet: публичная из `project-vpc`
* Security Group: `web-security-group`

![8](screenshots/scr8.jpg)

После запуска — подключиться по SSH.

![9](screenshots/scr9.jpg)

### Установка MySQL клиента:

```bash
sudo dnf update -y
sudo dnf install -y mariadb105
```

MariaDB-клиент полностью совместим с MySQL и подходит для подключения к RDS.

![10](screenshots/scr10.jpg)

---

# Шаг 4. Подключение к базе данных и CRUD-операции

### 1. Подключение:

```bash
mysql -h <RDS_ENDPOINT> -u admin -p
```
![10](screenshots/scr10.jpg)

Выбрать базу:

```sql
USE project_db;
```

---

## 2. Создание таблиц (связь 1 → many)

![11](screenshots/scr11.jpg)

### categories

```sql
CREATE TABLE categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL
);
```

### todos

```sql
CREATE TABLE todos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    status VARCHAR(50) DEFAULT 'pending',
    category_id INT,
    FOREIGN KEY (category_id) REFERENCES categories(id)
);
```

---

## 3. Вставка данных

```sql
INSERT INTO categories (name) VALUES
('Дом'),
('Работа'),
('Учёба');
```

```sql
INSERT INTO todos (title, status, category_id) VALUES
('Помыть посуду', 'pending', 1),
('Завершить отчёт', 'in_progress', 2),
('Подготовиться к экзамену', 'pending', 3),
('Починить дверь', 'done', 1);
```
![12](screenshots/scr12.jpg)
---

## 4. JOIN-запрос

![11](screenshots/scr11.jpg)
![13](screenshots/scr13.jpg)

### Получить все задачи с категориями:
```sql
SELECT t.id, t.title, t.status, c.name AS category
FROM todos t
JOIN categories c ON t.category_id = c.id;
```

### Выбрать задачи только из категории "Работа":
```sql
SELECT t.title, t.status
FROM todos t
JOIN categories c ON t.category_id = c.id
WHERE c.name = 'Работа';
```

### Посчитать количество задач в каждой категории:
```sql
SELECT c.name, COUNT(t.id) AS tasks_count
FROM categories c
LEFT JOIN todos t ON t.category_id = c.id
GROUP BY c.id;
```
---

# Шаг 5. Создание Read Replica

RDS → выбрать базу → **Actions → Create read replica**

Параметры:

* **Identifier:** `project-rds-mysql-read-replica`
* Class: `db.t3.micro`
* Storage: gp3
* Monitoring: off
* Public access: No
* Security group: db-mysql-security-group

![15](screenshots/scr15.jpg)

После запуска сохранить **replica endpoint**.

---

## Подключение к реплике:

```bash
mysql -h <REPLICA_ENDPOINT> -u admin -p
```
![16](screenshots/scr16.jpg)
### SELECT — работает

### INSERT/UPDATE — ошибка (реплика только для чтения)

---

## Контрольные выводы

### Какие данные отображаются на реплике?

Те же, что и на master, синхронизированные через механизм асинхронной репликации.

### Почему нельзя делать INSERT/UPDATE?

Read Replica работает в режиме **read-only** — в неё нельзя вносить изменения.

### Что происходит после добавления новой записи на master?

Через короткое время (несколько секунд) запись появляется на реплике — это результат репликации.

---

## Зачем нужны Read Replicas?

* масштабирование нагрузки на чтение;
* повышение производительности SELECT-запросов;
* вынос аналитических/отчётных запросов на отдельный экземпляр;
* улучшение отклика для приложений, распределённых по регионам.

---

# Шаг 6. Подключение Master/Replica и реализация CRUD

В рамках шага 6 был создан один PHP-файл, который реализует:

* подключение к **Master RDS** и **Read Replica RDS**;
* выполнение операций **Create / Update / Delete** через мастер;
* выполнение **Read** через реплику;
* простое веб-интерфейс CRUD для списка задач.

![17](screenshots/scr17.jpg)
---

## На EC2 установить необходимые компоненты:

```bash
sudo dnf install -y httpd php php-mysqlnd php-pdo
sudo systemctl enable httpd
sudo systemctl start httpd
```

Код приложения помещается в:

```
/var/www/html/
```

---

## **1. Соединение с RDS Master и Read Replica**

В начале файла выполнено создание двух отдельных подключений:

```php
$MASTER_HOST  = "project-rds-mysql-prod....rds.amazonaws.com";
$REPLICA_HOST = "project-rds-mysql-read-replica....rds.amazonaws.com";

$master  = new mysqli($MASTER_HOST,  $DB_USER, $DB_PASS, $DB_NAME);
$replica = new mysqli($REPLICA_HOST, $DB_USER, $DB_PASS, $DB_NAME);
```

**Назначение:**

* **master** — принимает все изменения данных (INSERT, UPDATE, DELETE);
* **replica** — используется только для SELECT.

Таким образом продемонстрирована правильная архитектура read-scaling.

---

## **2. Реализация операций CRUD**

### **Create**

Добавление новой задачи в таблицу `todos`:

```php
$master->query("INSERT INTO todos (title, category_id) VALUES ('$title', $category)");
```

### **Update**

Обновление названия и статуса задачи:

```php
$master->query("UPDATE todos SET title='$title', status='$status' WHERE id=$id");
```

### **Delete**

Удаление задачи:

```php
$master->query("DELETE FROM todos WHERE id=$id");
```

Все изменения выполняются **только через master**.

---

## **3. Чтение данных через Read Replica**

Для оптимизации нагрузки запросы на чтение выполнены на реплику:

```php
$todos = $replica->query("SELECT * FROM todos ORDER BY id DESC");
$categories = $replica->query("SELECT * FROM categories");
```

Это подтверждает корректную настройку репликации и разнесение read/write.

---

## **4. HTML-интерфейс**

Созданы формы для:

* добавления задачи,
* редактирования задачи,
* удаления задачи.

Отдельная таблица отображает все данные, полученные **с реплики**, что визуально подтверждает её работу.

---

# Итоги работы

В ходе лабораторной работы были выполнены следующие задачи:

* Настроена сеть AWS и необходимые группы безопасности.
* Развёрнут экземпляр базы данных MySQL в Amazon RDS.
* Создана и протестирована Read Replica.
* Выполнены CRUD-операции через EC2.

* Реализовано разделение нагрузки между master и replica в веб-приложении.

