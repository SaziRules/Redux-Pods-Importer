#import <Cocoa/Cocoa.h>
#import <WebKit/WebKit.h>

// macOS WebKit DOM/layout capture for the self-contained synthetic HTML harness.
int main(int argc, const char *argv[]) {
    @autoreleasepool {
        if (argc != 3) return 2;
        [NSApplication sharedApplication];
        NSData *input = [NSData dataWithContentsOfFile:@(argv[1])];
        NSArray *pages = [NSJSONSerialization JSONObjectWithData:input options:0 error:NULL];
        NSString *output = @(argv[2]);
        if (!pages.count) return 2;
        for (NSDictionary *page in pages) {
            @autoreleasepool {
                int width = [page[@"width"] intValue];
                WebView *view = [[WebView alloc] initWithFrame:NSMakeRect(0, 0, width, 900) frameName:nil groupName:nil];
                NSString *body = [NSString stringWithContentsOfFile:page[@"file"] encoding:NSUTF8StringEncoding error:NULL];
                [[view mainFrame] loadHTMLString:body baseURL:[NSURL URLWithString:@"https://fixture.invalid/wp-admin/admin.php"]];
                NSDate *deadline = [NSDate dateWithTimeIntervalSinceNow:45];
                BOOL complete = NO;
                while ([deadline timeIntervalSinceNow] > 0) {
                    [[NSRunLoop currentRunLoop] runUntilDate:[NSDate dateWithTimeIntervalSinceNow:0.025]];
                    NSString *error = [view stringByEvaluatingJavaScriptFromString:@"window.qaError || ''"];
                    if (error.length) { fprintf(stderr, "%s: %s\n", [page[@"name"] UTF8String], error.UTF8String); return 1; }
                    NSString *name = [view stringByEvaluatingJavaScriptFromString:@"window.qaShot || ''"];
                    if (name.length) {
                        if (output.length) {
                            NSBitmapImageRep *bitmap = [view bitmapImageRepForCachingDisplayInRect:view.bounds];
                            [view cacheDisplayInRect:view.bounds toBitmapImageRep:bitmap];
                            NSData *png = [bitmap representationUsingType:NSBitmapImageFileTypePNG properties:@{}];
                            NSString *filename = [NSString stringWithFormat:@"fixture-%d-%@.png",width,name];
                            if (![png writeToFile:[output stringByAppendingPathComponent:filename] atomically:YES]) return 1;
                        }
                        [view stringByEvaluatingJavaScriptFromString:@"window.qaShot='';window.qaContinue();"];
                    }
                    if ([[view stringByEvaluatingJavaScriptFromString:@"window.qaDone ? 'yes' : ''"] isEqualToString:@"yes"]) {complete=YES;break;}
                }
                [view close];
                [view release];
                if (!complete) {fprintf(stderr, "WebKit timed out: %s\n", [page[@"name"] UTF8String]); return 1;}
                printf("PASS WebKit %s\n",[page[@"name"] UTF8String]);
                fflush(stdout);
            }
        }
    }
    return 0;
}
