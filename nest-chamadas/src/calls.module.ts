import { Module } from '@nestjs/common';
import { CallsGateway } from './calls.gateway';
import { CallsService } from './calls.service';
import { CallsController } from './calls.controller';
import { PolarisAuthService } from './polaris-auth.service';

@Module({
  controllers: [CallsController],
  providers: [CallsGateway, CallsService, PolarisAuthService],
  exports: [CallsService],
})
export class CallsModule {}
