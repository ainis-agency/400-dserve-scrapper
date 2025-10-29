const puppeteer = require('puppeteer');
const { exec } = require('child_process');
const { writeFileSync, unlinkSync } = require('fs');

const CONFIG = {
  targetUrl: 'https://order.dserve.app/b3fe3fdc-afe3-413b-a3d9-a917ac2eae81',
  tempFile: 'temp_scraped.html',
  phpScript: 'generate-json.php'
};

const fetchRenderedHTML = async (url) => {
  const browser = await puppeteer.launch({ headless: true });
  const page = await browser.newPage();
  
  await page.goto(url, { waitUntil: 'networkidle2' });
  const content = await page.content();
  
  await browser.close();
  return content;
};

const executePhpProcessor = (htmlFile) => {
  return new Promise((resolve, reject) => {
    exec(`php ${CONFIG.phpScript} "${htmlFile}"`, (error, stdout, stderr) => {
      if (error) return reject(error);
      if (stderr) return reject(new Error(stderr));
      resolve(stdout);
    });
  });
};

const cleanupTempFile = (filePath) => {
  try {
    unlinkSync(filePath);
  } catch (err) {
    console.error(`Failed to cleanup ${filePath}:`, err.message);
  }
};

(async () => {
  try {
    console.log('Starting scraper...');
    
    const html = await fetchRenderedHTML(CONFIG.targetUrl);
    console.log('HTML scraped successfully');
    
    writeFileSync(CONFIG.tempFile, html);
    console.log('Processing with PHP...');
    
    const output = await executePhpProcessor(CONFIG.tempFile);
    console.log('PHP Output:');
    console.log(output);
    
    cleanupTempFile(CONFIG.tempFile);
    console.log('Process completed!');
  } catch (error) {
    console.error('Error during scraping:', error);
    cleanupTempFile(CONFIG.tempFile);
  }
})();