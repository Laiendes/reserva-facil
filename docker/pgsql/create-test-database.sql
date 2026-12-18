-- Executado apenas na primeira inicialização do volume do PostgreSQL.
-- Cria o banco de testes isolado; não toca em reserva_facil.
SELECT 'CREATE DATABASE reserva_facil_test'
WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = 'reserva_facil_test')\gexec
