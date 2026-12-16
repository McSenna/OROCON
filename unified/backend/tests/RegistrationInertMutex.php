<?php
declare(strict_types=1);
/** Transport-only fixture. Never represents native SQL/concurrency acceptance. */
final class RegistrationInertMutexStatement extends PDOStatement {
    public function __construct(private readonly string $value){}
    public function execute(?array $params=null):bool{return true;}
    public function fetchColumn(int $column=0):mixed{return $this->value;}
}
trait RegistrationInertMutex {
    public function query(string $sql,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        if($sql!=='SELECT DATABASE()')throw new LogicException('UNEXPECTED_INERT_QUERY');
        return new RegistrationInertMutexStatement('oroconnect_inert_fixture');
    }
    public function prepare(string $sql,array $options=[]):PDOStatement|false {
        if(!in_array($sql,['SELECT GET_LOCK(?,0)','SELECT RELEASE_LOCK(?)'],true))throw new LogicException('UNEXPECTED_INERT_PREPARE');
        return new RegistrationInertMutexStatement('1');
    }
}
