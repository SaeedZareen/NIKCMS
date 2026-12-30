import {defineConfig} from '@playwright/test';
export default defineConfig({
  timeout:180000,testDir:'./tests', testMatch:'**/*.spec.mjs', workers:1, fullyParallel:false,
  reporter:[['list'],['html',{open:'never'}]],
  use:{baseURL:'http://127.0.0.1:8085',headless:true,screenshot:'only-on-failure',trace:'retain-on-failure',browserName:process.env.BROWSER||'chromium'},
  webServer:{command:'php -S 127.0.0.1:8085 -t public',url:'http://127.0.0.1:8085/index.php?r=/install',timeout:30000}
});
