\set password `cat /run/database/value`
CREATE ROLE farcheck LOGIN PASSWORD :'password';
ALTER DATABASE farcheck OWNER TO farcheck;
