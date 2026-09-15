// Bootstrap montado a partir do main-ts-snippet.txt do repositório, sem
// alterar NENHUM dos cinco fontes do serviço. O objetivo é rodar o
// gateway REAL, não uma imitação dele.
import 'reflect-metadata';
import { NestFactory } from '@nestjs/core';
import { NestExpressApplication } from '@nestjs/platform-express';
import { Module } from '@nestjs/common';
import { join } from 'path';
import { CallsModule } from './calls.module';

@Module({ imports: [CallsModule] })
class AppModule {}

async function bootstrap() {
  const app = await NestFactory.create<NestExpressApplication>(AppModule, { logger: ['error', 'warn'] });
  app.enableCors({ origin: true, credentials: true });
  app.useStaticAssets(join(__dirname, '..', 'public'));
  await app.listen(2705);
  console.log('chamadas de pe na 2705');
}
bootstrap();
